from concurrent.futures import ThreadPoolExecutor
from http.cookiejar import CookieJar
from urllib.request import build_opener, HTTPCookieProcessor
from secrets import token_hex


def verify_reorder(call, admin, order_id, buyer, other, login_again, pid, category):
    path = f'/orders/{order_id}/reorder'
    call(path, expected=401)
    call(path, token=other, expected=404)
    call(path, 'POST', {'revision': 'old'}, other, 404)
    call(path, 'POST', {}, buyer, 422)
    preview = call(path, token=buyer)
    item, = preview['items']
    assert item['quantity'] == 1 and item['requested'] == 2
    assert call('/cart', token=buyer)['items'] == []
    admin(f'/products/{pid}', 'PATCH', {'price': 21700})
    call(path, 'POST', {'revision': preview['revision']}, buyer, 409)
    assert call('/cart', token=buyer)['items'] == []
    extra = admin('/products', 'POST', dict(name='Keep in cart', categoryId=category,
                  description='Other line', currency='UZS', price=500, stock=10,
                  unit='kg', published=True), 201)['id']
    call(f'/cart/items/{extra}', 'PUT', {'quantity': 2}, buyer)
    preview = call(path, token=buyer)
    assert preview['items'][0]['oldPrice'] == 21500 and preview['items'][0]['price'] == 21700
    with ThreadPoolExecutor(2) as pool:
        results = list(pool.map(lambda _: call(path, 'POST', {'revision': preview['revision']},
                                               buyer, (200, 409)), range(2)))
    assert sum('items' in r for r in results) == 1
    assert call(path, token=buyer)['items'][0]['quantity'] == 0
    cart = call('/cart', token=login_again(None))
    assert {r['product']['id']: r['quantity'] for r in cart['items']} == {pid: 1, extra: 2}
    assert call('/orders', token=buyer)['total'] == 1
    assert call(f'/products/{pid}')['stock'] == 1
    guest = build_opener(HTTPCookieProcessor(CookieJar()))
    call(f'/cart/items/{extra}', 'PUT', {'quantity': 1}, client=guest)
    pack, = admin(f'/products/{extra}/variants')
    admin(f"/variants/{pack['id']}", "PATCH", dict(lowStockThreshold=0))
    admin(f"/variants/{pack['id']}/adjust-stock", 'POST',
          dict(quantityDelta=-9, reason='inventory_count'), 200, {'Idempotency-Key': token_hex(16)})
    saved = call('/cart', token=login_again(guest))['items']
    assert next(r for r in saved if r['product']['id'] == extra)['quantity'] == 2
    assert call('/cart', client=guest)['items'] == []
    for product in (pid, extra):
        call(f'/cart/items/{product}', 'PUT', {'quantity': 0}, buyer)
    admin(f'/products/{pid}', 'PATCH', {'price': 21500})
    admin(f'/products/{extra}', 'PATCH', {'published': False})
    print('Verified reorder ownership, price review, limited stock, concurrent replay and saved cart.')
