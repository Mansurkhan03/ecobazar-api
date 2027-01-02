<?php

declare(strict_types=1);

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use ArrayObject;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\Yaml\Yaml;

use function in_array;
use function preg_match_all;
use function str_starts_with;
use function strtoupper;
use function ucfirst;

#[AsDecorator(decorates: 'api_platform.openapi.factory')]
final readonly class ShopDocumentation implements OpenApiFactoryInterface
{
    public function __construct(private OpenApiFactoryInterface $inner)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $document = ($this->inner)($context);
        $routes = Yaml::parseFile(__DIR__ . '/../../docs/operations.yml');

        $contracts = Yaml::parseFile(__DIR__ . '/../../docs/responses.yml');
        $schemas = $document->getComponents()->getSchemas();

        foreach ($contracts['components']['schemas'] as $name => $schema) {
            $schemas[$name] = new ArrayObject($schema);
        }

        foreach ($routes as $path => $methods) {
            $item = new PathItem();

            foreach ($methods as $method => $fields) {
                $setter = 'with' . ucfirst($method);
                $item = $item->$setter($this->describe($path, $method, $fields, $contracts['paths'][$path][$method]['responses'] ?? []));
            }

            $document->getPaths()->addPath('/api' . $path, $item);
        }

        return $document;
    }

    private function describe(string $path, string $method, array $fields, array $responses): Operation
    {
        $parameters = [];
        preg_match_all('/\{(\w+)\}/', $path, $matches);

        foreach ($matches[1] as $name) {
            $parameters[] = new Parameter($name, 'path', required: true, schema: ['type' => $name === 'id' ? 'integer' : 'string']);
        }

        if (in_array($path, ['/admin/audit-logs','/admin/customers','/admin/staff'], true)) {
            $keys = match ($path) {
                '/admin/audit-logs' => ['actor','action','entityType','entityId','from','to'],
                '/admin/staff' => ['email'],
                default => [],
            };

            foreach (['page','limit',...$keys] as $key) {
                $parameters[] = new Parameter($key, 'query');
            }
        }

        if ($method === 'get' && in_array($path, ['/admin/products', '/admin/categories', '/admin/orders', '/admin/reviews', '/admin/delivery', '/admin/delivery-zones', '/admin/content'], true)) {
            $parameters[] = new Parameter('page', 'query', schema: ['type' => 'integer', 'minimum' => 1, 'default' => 1]);
            $parameters[] = new Parameter('limit', 'query', schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20]);

            foreach (['q', 'status'] as $key) {
                $parameters[] = new Parameter($key, 'query', schema: ['type' => 'string']);
            }
        }

        if ($path === "/admin/catalog/export") {
            foreach (["format","q","status","template"] as $key) {
                $parameters[] = new Parameter($key, "query", schema:["type" => "string"]);
            }
        }

        if ($path === '/admin/media' && $method === 'get') {
            $parameters[] = new Parameter('page', 'query', schema:['type' => 'integer','minimum' => 1]);
        }

        if ($path === '/categories') {
            $parameters[] = new Parameter('view', 'query', schema: ['type' => 'string', 'enum' => ['cards']]);
        }

        if ($path === '/products' && $method === 'get') {
            $parameters[] = new Parameter('relatedTo', 'query', schema:['type' => 'integer','minimum' => 1]);
            $parameters[] = new Parameter('categoryId', 'query', schema: ['type' => 'integer', 'minimum' => 1]);

            foreach (['q', 'category'] as $field) {
                $parameters[] = new Parameter($field, 'query', schema: ['type' => 'string']);
            }

            foreach (['minPrice', 'maxPrice'] as $field) {
                $parameters[] = new Parameter($field, 'query', description: 'Inclusive bound in minor units on an available active pack.', schema: ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647]);
            }

            $parameters[] = new Parameter('minRating', 'query', description: 'Minimum average approved rating.', schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 5]);
            $parameters[] = new Parameter('facets', 'query', description: 'Include global category counts and available price ceiling in minor units.', schema: ['type' => 'integer', 'enum' => [0, 1]]);
            $parameters[] = new Parameter('inStock', 'query', schema: ['type' => 'integer', 'enum' => [0, 1]]);
            $parameters[] = new Parameter('sort', 'query', schema: ['type' => 'string', 'enum' => ['price']]);
            $parameters[] = new Parameter('page', 'query', schema: ['type' => 'integer', 'minimum' => 1]);
        }

        if ($path === '/admin/analytics') {
            foreach (['from', 'to'] as $key) {
                $parameters[] = new Parameter($key, 'query', schema: ['type' => 'string', 'format' => 'date']);
            }
        }

        if ($path === '/admin/inventory/movements') {
            foreach (['productId', 'variantId', 'sku', 'reason', 'from', 'to', 'page', 'limit'] as $key) {
                $parameters[] = new Parameter($key, 'query');
            }
        }

        if ($path === '/orders' && $method === 'get') {
            $parameters[] = new Parameter('page', 'query', schema: ['type' => 'integer', 'minimum' => 1, 'default' => 1]);
            $parameters[] = new Parameter('limit', 'query', schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10]);
        }

        if (in_array($path, ['/orders', '/orders/{id}/returns', '/admin/orders/{id}/refunds', '/admin/variants/{id}/adjust-stock'], true) && $method === 'post') {
            $parameters[] = new Parameter('Idempotency-Key', 'header', required: true, schema: ['type' => 'string']);
        }

        $webhook = $path === '/payments/payme/webhook';

        if (!$webhook) {
            $parameters[] = new Parameter('Accept-Language', 'header', description: 'Preferred language for error messages (en, uz, ru). Unknown messages fall back to English. Codes and property paths are stable.', schema: ['type' => 'string', 'example' => 'uz']);
        }

        $operation = new Operation(
            tags: $webhook ? ['Payme'] : [str_starts_with($path, '/admin/') ? 'Administration' : 'Storefront'],
            summary: $webhook ? 'Merchant JSON-RPC with HTTP Basic authentication (Paycom)' : strtoupper($method) . ' ' . $path,
            description: $path === '/me' ? 'Profile with addresses, roles and capabilities. Use GET /orders for paginated order history.' : null,
            parameters: $parameters,
            requestBody: $fields === [] ? null : $this->describeBody($fields),
        );

        if ($responses !== []) {
            foreach ($responses as $status => $response) {
                $operation->addResponse(new Response(description: $response['description'], content: new ArrayObject($response['content'])), $status);
            }

            return $operation;
        }

        return $operation->addResponse(new Response(description: $webhook ? 'JSON-RPC result or error. See docs/payment_transaction.md.' : 'See the storefront and Admin contracts for response fields and status codes.'));
    }

    private function describeBody(array $fields): RequestBody
    {
        $properties = new ArrayObject();

        foreach ($fields as $field) {
            $properties[$field] = match ($field) {
                'id' => ['oneOf' => [['type' => 'integer'], ['type' => 'string']]],
                'roles', 'topics' => ['type' => 'array','items' => ['type' => 'string']],
                'translations','params' => ['type' => 'object'],
                'items', 'variants' => ['type' => 'array', 'items' => ['type' => 'object']],
                'position', 'discountValue', 'expectedTotal' => ['type' => 'integer'],
                'mobileImageId','endsAt','imageId', 'promoId', 'deliveryZoneId', 'maxDiscountAmount', 'minCartTotal', 'startsAt', 'expiresAt', 'usageLimit', 'perCustomerLimit' => ['type' => 'integer', 'nullable' => true],
                'variantId', 'stockQuantity', 'sortOrder', 'lowStockThreshold', 'quantityDelta', 'expectedQuantity', 'amount', 'returnId', 'rating', 'quantity', 'delivery', 'quoteId', 'version', 'categoryId', 'price', 'stock', 'fee' => ['type' => 'integer'],
                'inLibrary','isFeatured', 'isActive', 'visible', 'published', 'enabled' => ['type' => 'boolean'],
                'file' => ['type' => 'string', 'format' => $fields === ['file'] ? 'binary' : 'byte'],
                'imageIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'paymentMethods' => ['type' => 'array', 'items' => ['type' => 'string']],
                default => ['type' => 'string'],
            };
        }

        $media = $fields === ['file'] ? 'multipart/form-data' : 'application/json';
        $content = new ArrayObject([$media => ['schema' => ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false]]]);

        return new RequestBody(content: $content, required: true);
    }
}

