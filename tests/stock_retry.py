from concurrent.futures import ThreadPoolExecutor
from secrets import token_hex


def create_stock_fixture(admin, category):
    product = admin('/products', 'POST', dict(name='Retry '+token_hex(6), categoryId=category,
                    description='Stock retry fixture', currency='UZS', price=10000,
                    stock=2, unit='kg', published=False), 201)
    return admin(f"/products/{product['id']}/variants")[0]


def verify_stock_retry(admin, category):
    first, other = (create_stock_fixture(admin, category) for _ in range(2))
    key = token_hex(16)
    body = dict(quantityDelta=4, reason='manual_restock', note='Delivery')

    def adjust(variant=first, data=body, request_key=key, status=200):
        headers = {} if request_key is None else {'Idempotency-Key': request_key}
        return admin(f"/variants/{variant['id']}/adjust-stock", 'POST', data, status, headers)

    def balance(variant):
        return admin(f"/products/{variant['productId']}/variants")[0]['stockQuantity']

    def audit():
        return admin('/audit-logs?limit=1')

    def movements():
        return admin(f"/inventory/movements?variantId={first['id']}&reason=manual_restock")

    before = audit()['total']
    for invalid in (None, '   ', 'x'*129):
        adjust(request_key=invalid, status=422)
    with ThreadPoolExecutor(max_workers=4) as pool:
        results = list(pool.map(lambda _: adjust(), range(4)))
    original = results[0]
    assert all(result == original for result in results)
    assert adjust(request_key=' '+key+' ') == original
    assert original['stockBefore'] == 2 and original['stockAfter'] == original['stockQuantity'] == 6
    assert 'idempotencyKey' not in original['movement']
    for change in (dict(quantityDelta=3), dict(reason='inventory_count'), dict(note='Different')):
        adjust(data={**body, **change}, status=409)
    adjust(variant=other, status=409)
    assert balance(first) == 6 and balance(other) == 2
    assert admin(f"/products/{first['productId']}")['stock'] == 6
    movement, = movements()['items']
    assert movement['id'] == original['movement']['id']
    assert (movement['stockBefore'], movement['stockAfter']) == (2, 6)
    log = audit()
    assert log['total'] == before+1 and log['items'][0]['action'] == 'variant.stock_adjusted'
    assert log['items'][0]['changes'] == {'before': {'stockQuantity': 2}, 'after': {'stockQuantity': 6}}

    second = adjust(request_key=token_hex(16))
    assert (second['stockBefore'], second['stockAfter']) == (6, 10)
    assert adjust() == {**original, 'stockQuantity': 10}
    assert balance(first) == 10 and movements()['total'] == 2 and audit()['total'] == before+2

    # Distinct product locks can race for a single global key.
    shared = token_hex(16)
    def compete(variant):
        result = adjust(variant, request_key=shared, status=(200, 409))
        if 'movement' in result:
            return 200
        assert 'Idempotency-Key' in result['detail'], result
        return 409

    with ThreadPoolExecutor(max_workers=2) as pool:
        assert sorted(pool.map(compete, [first, other])) == [200, 409]
    assert (balance(first), balance(other)) in [(14, 2), (10, 6)]
    assert audit()['total'] == before+3
    print('Verified stock retries, concurrent key collisions, ledger balances and single audit writes.')
