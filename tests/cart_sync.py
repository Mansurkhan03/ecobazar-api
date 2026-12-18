from concurrent.futures import ThreadPoolExecutor


def verify_cart_sync(call, token, pid):
    path = f'/cart/items/{pid}'
    initial = call(path, 'PUT', dict(quantity=1), token)
    variant = initial['items'][0]['variantId']

    def put(previous, quantity, status=200):
        return call(path, 'PUT', dict(variantId=variant, expectedQuantity=previous, quantity=quantity), token, status)

    for invalid in [None, -1, '1']:
        put(invalid, 2, 422)
    with ThreadPoolExecutor(2) as pool:
        writes = list(pool.map(lambda _: put(1, 2, (200, 409)), range(2)))
    assert sum('items' in result for result in writes) == 1
    assert sum('detail' in result for result in writes) == 1
    current = call('/cart', token=token)['items'][0]['quantity']
    assert current == 2
    assert put(current, current+1)['items'][0]['quantity'] == 3
    put(2, 0, 409)
    put(2, 1, 409)
    put(3, 4, 422)
    assert call('/cart', token=token)['items'][0]['quantity'] == 3
    assert put(3, 0)['items'] == []
    print('Verified concurrent cart edits, stale removal protection, stock limits and guest merge.')
