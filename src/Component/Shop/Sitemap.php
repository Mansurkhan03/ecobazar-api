<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use Doctrine\DBAL\Connection;
use XMLWriter;

use function gmdate;
use function max;
use function rawurlencode;
use function rtrim;

final readonly class Sitemap
{
    public function __construct(private Connection $database, private ParameterGetter $parameters, private Catalog $catalog)
    {
    }

    public function render(): string
    {
        $origin = rtrim($this->parameters->getString('shop.frontend'), '/');
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $categories = [];
        $latest = (int) $this->database->fetchOne('SELECT UNIX_TIMESTAMP(MAX(sitemap_updated_at)) FROM shop_category');

        foreach ($this->database->iterateAssociative('SELECT id, name, UNIX_TIMESTAMP(sitemap_updated_at) AS modified FROM shop_category WHERE visible = 1 ORDER BY id') as $row) {
            $categories[$row['id']] = (object) $row;
        }

        $sql = 'SELECT p.id, p.category_id, UNIX_TIMESTAMP(GREATEST(p.sitemap_updated_at, MAX(v.sitemap_updated_at))) AS modified
            FROM shop_product p JOIN shop_product_variant v ON v.product_id = p.id
            JOIN shop_category c ON c.id = p.category_id
            WHERE p.published = 1 AND c.visible = 1 AND p.currency = ?
            GROUP BY p.id, p.category_id, p.sitemap_updated_at HAVING MAX(v.is_active) = 1 ORDER BY p.id';

        foreach ($this->database->iterateAssociative($sql, [$this->catalog->currency()]) as $row) {
            $category = $categories[$row['category_id']] ?? null;

            if ($category !== null) {
                $modified = max((int) $row['modified'], (int) $category->modified);
                $category->latest = max($category->latest ?? 0, $modified);
                $this->writeUrl($xml, $origin . '/product/' . $row['id'], $modified);
            }
        }

        foreach ($categories as $category) {
            $modified = $category->latest ?? (int) $category->modified;
            $latest = max($latest, $modified);
            $this->writeUrl($xml, $origin . '/shop?category=' . rawurlencode($category->name), $modified);
        }

        $this->writeUrl($xml, $origin . '/', $latest);
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function writeUrl(XMLWriter $xml, string $url, int $modified): void
    {
        $xml->startElement('url');
        $xml->writeElement('loc', $url);

        if ($modified > 0) {
            $xml->writeElement('lastmod', gmdate('Y-m-d\TH:i:s\Z', $modified));
        }

        $xml->endElement();
    }
}

