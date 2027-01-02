<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Shop\Catalog;
use App\Component\Shop\Input;
use App\Component\Shop\ProductSelections;
use App\Controller\Base\AbstractController;
use Doctrine\DBAL\Connection;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function array_column;
use function array_filter;
use function array_map;
use function array_values;
use function in_array;
use function is_object;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function preg_match;
use function rtrim;
use function str_starts_with;
use function strlen;
use function substr;
use function time;

final class HomeController extends AbstractController
{
    public function __construct(private Connection $db, private Catalog $catalog)
    {
    }

    #[Route('/homepage', methods: ['GET'])]
    public function storefront(Request $request, ProductSelections $selections): JsonResponse
    {
        $now = time();
        $rows = $this->db->fetchAllAssociative('SELECT h.*, p.code, p.discount_type, p.discount_value,
            p.min_cart_total, p.max_discount_amount, p.currency, p.expires_at, p.per_customer_limit
            FROM shop_home_entry h LEFT JOIN shop_promo_code p ON p.id = h.promo_id
            WHERE h.published = 1 AND (h.starts_at IS NULL OR h.starts_at<=?) AND (h.ends_at IS NULL OR h.ends_at>?)
            AND (h.category_id IS NULL OR EXISTS (SELECT 1 FROM shop_category c WHERE c.id=h.category_id AND c.visible=1))
            AND (h.promo_id IS NULL OR
                (p.is_active = 1 AND p.currency = ? AND (p.starts_at IS NULL OR p.starts_at <= ?)
                AND (p.expires_at IS NULL OR p.expires_at >= ?)
                AND (p.usage_limit IS NULL OR p.used_count < p.usage_limit)))
            ORDER BY h.position, h.id', [$now,$now,$this->catalog->currency(), $now, $now]);

        $images = $this->images($rows, $request);
        $items = [];

        foreach ($rows as $row) {
            $item = $this->view($row, $images);

            if ($row['code'] !== null) {
                // The checkout promotion is authoritative, including after a code is edited.
                $item['title'] = $row['code'];
                $item['promo'] = [
                    'code' => $row['code'], 'type' => $row['discount_type'],
                    'value' => (int) $row['discount_value'], 'currency' => $row['currency'],
                    'minimum' => (int) $row['min_cart_total'], 'cap' => (int) $row['max_discount_amount'],
                    'expiresAt' => (int) $row['expires_at'], 'perCustomer' => (int) $row['per_customer_limit'],
                ];
            }
            unset($item['published'], $item['promoId']);
            $items[] = $item;
        }

        $sections = $selections->sections($request, $items);
        $visibleProducts = array_column([...$sections['featured'],...$sections['deal']], 'id');
        $items = array_values(array_filter($items, static fn ($entry) => !$entry['productId'] || in_array($entry['productId'], $visibleProducts, true)));
        $curated = (bool) $this->db->fetchOne("SELECT 1 FROM shop_home_entry WHERE kind='category' AND published=1 AND (starts_at IS NULL OR starts_at<=UNIX_TIMESTAMP()) AND (ends_at IS NULL OR ends_at>UNIX_TIMESTAMP()) LIMIT 1");
        $next = $this->db->fetchOne("SELECT MIN(boundary) FROM (
            SELECT starts_at AS boundary FROM shop_home_entry WHERE published=1
            UNION ALL SELECT ends_at FROM shop_home_entry WHERE published=1
            UNION ALL SELECT p.starts_at FROM shop_promo_code p JOIN shop_home_entry e ON e.promo_id=p.id WHERE e.published=1 AND p.is_active=1
            UNION ALL SELECT p.expires_at+1 FROM shop_promo_code p JOIN shop_home_entry e ON e.promo_id=p.id WHERE e.published=1 AND p.is_active=1
        ) deadlines WHERE boundary>?", [$now]);
        return new JsonResponse(['items' => $items, 'serverTime' => $now,'nextChange' => $next ? (int)$next : null, 'sections' => $sections, 'curatedCategories' => $curated], 200, ['Cache-Control' => 'no-store']);
    }

    #[IsGranted('shop.administration')]
    #[Route('/admin/homepage', methods: ['GET', 'POST'])]
    public function collection(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $this->db->insert('shop_home_entry', $this->fields($request));
            return new JsonResponse($this->single((int) $this->db->lastInsertId(), $request), 201);
        }

        $rows = $this->db->fetchAllAssociative('SELECT * FROM shop_home_entry ORDER BY position, id');
        $images = $this->images($rows, $request);
        return new JsonResponse(['storefrontUrl' => rtrim($this->getParameter('shop.frontend'), '/'),'items' => array_map(fn ($row) => $this->view($row, $images), $rows)]);
    }

    #[IsGranted('shop.administration')]
    #[Route('/admin/homepage/{id<\d+>}', methods: ['PUT', 'DELETE'])]
    public function modify(int $id, Request $request): JsonResponse
    {
        $this->find($id);

        if ($request->isMethod('DELETE')) {
            $this->db->delete('shop_home_entry', ['id' => $id]);
            return new JsonResponse(null, 204);
        }

        $this->db->update('shop_home_entry', $this->fields($request), ['id' => $id]);
        return new JsonResponse($this->single($id, $request));
    }

    private function find(int $id): array
    {
        return $this->db->fetchAssociative('SELECT * FROM shop_home_entry WHERE id = ?', [$id]) ?: throw new NotFoundHttpException();
    }

    private function single(int $id, Request $request): array
    {
        $row = $this->find($id);
        return $this->view($row, $this->images([$row], $request));
    }

    private function images(array $rows, Request $request): array
    {
        return $this->catalog->images([...array_column($rows, 'image_id'), ...array_column($rows, 'mobile_image_id')], $request);
    }

    private function view(array $row, array $images): array
    {
        return [
            'id' => (int) $row['id'], 'kind' => $row['kind'], 'title' => $row['title'],
            'translations' => json_decode($row['translations'] ?? '{}'),
            'mobileMedia' => $images[$row['mobile_image_id']] ?? null,
            'buttonText' => $row['button_text'],
            'startsAt' => $row['starts_at'], 'endsAt' => $row['ends_at'],
            'productId' => $row['product_id'], 'categoryId' => $row['category_id'],
            'media' => $images[$row['image_id']] ?? null,
            'body' => $row['body'], 'image' => $images[$row['image_id']]->url ?? $row['image'], 'target' => $row['target'],
            'position' => (int) $row['position'], 'rating' => (int) $row['rating'],
            'published' => (bool) $row['published'],
            'promoId' => $row['promo_id'] === null ? null : (int) $row['promo_id'],
        ];
    }

    private function fields(Request $request): array
    {
        $input = Input::read($request, 'kind', 'title', 'body', 'image', 'imageId', 'target', 'position', 'published', 'promoId', 'rating', 'translations', 'buttonText', 'mobileImageId', 'startsAt', 'endsAt', 'productId', 'categoryId');
        $kind = $input->kind ?? '';
        $discount = in_array($kind, ['hero', 'side', 'season','deal'], true);

        if (!$discount && !in_array($kind, ['campaign', 'news', 'testimonial','slide','banner','seasonal','gallery','featured','category'], true)) {
            Input::reject('kind');
        }
        $published = Input::flag($input->published ?? false, 'published');
        $promo = $input->promoId ?? null;

        if ($discount && $published && $promo === null) {
            Input::reject('promoId');
        }

        if ($promo !== null && (!$discount || !$this->db->fetchOne('SELECT id FROM shop_promo_code WHERE id = ?', [Input::number($promo, 'promoId', 1)]))) {
            Input::reject('promoId');
        }
        $target = $kind === 'testimonial' ? '' : Input::text($input->target ?? '/shop', 'target', 512);

        if ($target !== '' && !preg_match('~^/(?:shop|product/[0-9]+|info/[a-z0-9-]+)(?:\?[a-zA-Z0-9%&=+._-]+)?$~D', $target)) {
            Input::reject('target');
        }
        $imageId = $input->imageId ?? null;

        if ($imageId !== null && !$this->db->fetchOne('SELECT id FROM shop_media WHERE id = ?', [Input::number($imageId, 'imageId', 1)])) {
            Input::reject('imageId');
        }
        $image = $imageId === null ? ($input->image ?? '') : '';

        if (!is_string($image) || strlen($image) > 512 || ($image !== '' && !preg_match('~^(?:/(?:home|shopery|uploads)/|https://[a-zA-Z0-9.-]+/)[a-zA-Z0-9/_-]+\.(?:webp|avif|jpe?g|png)$~iD', $image))) {
            Input::reject('image');
        }
        $body = $input->body ?? '';
        $start = isset($input->startsAt) ? Input::number($input->startsAt, 'startsAt', 0, 253402300799) : null;
        $end = isset($input->endsAt) ? Input::number($input->endsAt, 'endsAt', 1, 253402300799) : null;

        if ($end !== null && $start !== null && $end <= $start) {
            Input::reject('endsAt');
        }
        $mobile = isset($input->mobileImageId) ? Input::number($input->mobileImageId, 'mobileImageId', 1) : null;

        if ($mobile && !$this->db->fetchOne('SELECT id FROM shop_media WHERE id=?', [$mobile])) {
            Input::reject('mobileImageId');
        }
        $product = $category = null;

        if (in_array($kind, ['featured','deal'], true)) {
            $product = Input::number($input->productId ?? null, 'productId', 1);

            if (!$this->db->fetchOne('SELECT id FROM shop_product WHERE id=?', [$product])) {
                Input::reject('productId');
            }
        }

        if ($kind === 'category') {
            $category = Input::number($input->categoryId ?? null, 'categoryId', 1);

            if (!$this->db->fetchOne('SELECT id FROM shop_category WHERE id=?', [$category])) {
                Input::reject('categoryId');
            }
        }

        if ($kind === 'gallery' && $published && !$imageId && !$image) {
            Input::reject('imageId');
        }
        $translations = $input->translations ?? new stdClass();

        if (!is_object($translations)) {
            Input::reject('translations');
        }

        foreach ($translations as $lang => $copy) {
            if (!in_array($lang, ['en','uz','ru'], true) || !is_object($copy)) {
                Input::reject('translations');
            }

            foreach ($copy as $field => $text) {
                $limit = match ($field) {
                    'buttonText' => 100,'title' => 255,'body' => $kind === 'news' ? 10000 : 500,
                    default => 0,
                };

                if (!$limit || !is_string($text) || mb_strlen($text) > $limit) {
                    Input::reject('translations');
                }
            }
        }

        if (str_starts_with($image, '/uploads/')) {
            $id = $this->db->fetchOne('SELECT id FROM shop_media WHERE BINARY filename = ?', [substr($image, 9)]);

            if (!$id) {
                Input::reject('image');
            }
            $imageId = (int) $id;
            $image = '';
        }

        return [
            'translations' => json_encode($translations, JSON_THROW_ON_ERROR),
            'button_text' => ($input->buttonText ?? '') === '' ? '' : Input::text($input->buttonText, 'buttonText', 100),
            'starts_at' => $start,'ends_at' => $end,'mobile_image_id' => $mobile,
            'product_id' => $product,'category_id' => $category,
            'kind' => $kind, 'title' => Input::text($input->title ?? null, 'title'),
            'body' => $body === '' && $kind !== 'testimonial' ? '' : Input::text($body, 'body', $kind === 'news' ? 10000 : 500),
            'image_id' => $imageId, 'image' => $image, 'target' => $target, 'promo_id' => $promo,
            'rating' => Input::number($input->rating ?? 5, 'rating', 1, 5),
            'position' => Input::number($input->position ?? 0, 'position'),
            'published' => (int) $published,
        ];
    }
}
