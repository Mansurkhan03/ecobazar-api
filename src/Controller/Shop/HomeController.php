<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Shop\Catalog;
use App\Component\Shop\Input;
use App\Controller\Base\AbstractController;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function array_column;
use function array_map;
use function in_array;
use function is_string;
use function preg_match;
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
    public function storefront(Request $request): JsonResponse
    {
        $now = time();
        $rows = $this->db->fetchAllAssociative('SELECT h.*, p.code, p.discount_type, p.discount_value,
            p.min_cart_total, p.max_discount_amount, p.currency, p.expires_at, p.per_customer_limit
            FROM shop_home_entry h LEFT JOIN shop_promo_code p ON p.id = h.promo_id
            WHERE h.published = 1 AND (h.promo_id IS NULL OR
                (p.is_active = 1 AND p.currency = ? AND (p.starts_at IS NULL OR p.starts_at <= ?)
                AND (p.expires_at IS NULL OR p.expires_at >= ?)
                AND (p.usage_limit IS NULL OR p.used_count < p.usage_limit)))
            ORDER BY h.position, h.id', [$this->catalog->currency(), $now, $now]);

        $images = $this->catalog->images(array_column($rows, 'image_id'), $request);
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

        return new JsonResponse(['items' => $items], 200, ['Cache-Control' => 'no-store']);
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
        $images = $this->catalog->images(array_column($rows, 'image_id'), $request);
        return new JsonResponse(['items' => array_map(fn ($row) => $this->view($row, $images), $rows)]);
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
        return $this->view($row, $this->catalog->images([$row['image_id']], $request));
    }

    private function view(array $row, array $images): array
    {
        return [
            'id' => (int) $row['id'], 'kind' => $row['kind'], 'title' => $row['title'],
            'media' => $images[$row['image_id']] ?? null,
            'body' => $row['body'], 'image' => $images[$row['image_id']]->url ?? $row['image'], 'target' => $row['target'],
            'position' => (int) $row['position'], 'rating' => (int) $row['rating'],
            'published' => (bool) $row['published'],
            'promoId' => $row['promo_id'] === null ? null : (int) $row['promo_id'],
        ];
    }

    private function fields(Request $request): array
    {
        $input = Input::read($request, 'kind', 'title', 'body', 'image', 'imageId', 'target', 'position', 'published', 'promoId', 'rating');
        $kind = $input->kind ?? '';
        $discount = in_array($kind, ['hero', 'side', 'season'], true);

        if (!$discount && !in_array($kind, ['campaign', 'news', 'testimonial'], true)) {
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

        if (str_starts_with($image, '/uploads/')) {
            $id = $this->db->fetchOne('SELECT id FROM shop_media WHERE BINARY filename = ?', [substr($image, 9)]);

            if (!$id) {
                Input::reject('image');
            }
            $imageId = (int) $id;
            $image = '';
        }

        return [
            'kind' => $kind, 'title' => Input::text($input->title ?? null, 'title'),
            'body' => $body === '' && $kind !== 'testimonial' ? '' : Input::text($body, 'body', $kind === 'news' ? 10000 : 500),
            'image_id' => $imageId, 'image' => $image, 'target' => $target, 'promo_id' => $promo,
            'rating' => Input::number($input->rating ?? 5, 'rating', 1, 5),
            'position' => Input::number($input->position ?? 0, 'position'),
            'published' => (int) $published,
        ];
    }
}
