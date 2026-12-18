from secrets import token_hex


def verify_checkout_pricing(call, admin, buyer, pid, delivery):
    cart = f'/cart/items/{pid}'
    call(cart, 'PUT', dict(quantity=0), buyer)
    variants = f'/products/{pid}/variants'
    variant = admin(variants, 'POST', dict(sku='PRICE-TEST', label='750 g', price=40000, stockQuantity=6), 201)
    vid = variant['id']
    call(cart, 'PUT', dict(quantity=2, variantId=vid), buyer)
    promo = admin('/promo-codes', 'POST', dict(code='REVIEW', discountType='percentage',
                                              discountValue=10, usageLimit=1), 201)

    def quote():
        return call('/checkout/quote', 'POST', dict(address='Market Street', delivery=delivery,
                    payment='cash', promoCode='REVIEW'), buyer)

    def submit(q, expected, status, key=None):
        return call('/orders', 'POST', dict(quoteId=q['id'], expectedTotal=expected, promoCode='REVIEW'),
                    buyer, status, {'Idempotency-Key': key or token_hex(12)})

    def check(q, price):
        line, = q['items']
        assert (line['productId'], line['variantId'], line['sku'], line['variantLabel']) == (pid, vid, 'PRICE-TEST', '750 g')
        assert line['title'] == line['name'] and line['quantity'] == 2
        assert line['unitPrice'] == line['price'] == price
        assert line['lineTotal'] == line['amount'] == q['subtotal'] == price * 2
        assert q['shippingFee'] == 4500 and q['discountAmount'] == price // 5
        assert q['total'] == q['subtotal'] - q['discountAmount'] + q['shippingFee']

    def snapshot():
        return (call('/orders', token=buyer)['total'],
                next(v['stockQuantity'] for v in admin(variants) if v['id'] == vid),
                admin('/promo-codes/'+str(promo['id']))['usedCount'],
                admin(f'/inventory/movements?variantId={vid}&reason=sale')['total'])

    initial = quote()
    check(initial, 40000)
    before = snapshot()
    submit(initial, str(initial['total']), 422)
    admin(f'/variants/{vid}', 'PATCH', dict(price=49000))
    fresh = quote()
    check(fresh, 49000)
    # Both the expected amount and the saved fingerprint independently veto placement.
    submit(fresh, initial['total'], 409)
    submit(initial, fresh['total'], 409)
    conflict = submit(initial, initial['total'], 409)
    assert conflict['code'] == 'PRICE_CHANGED' and conflict['message']
    revised = conflict['quote']
    check(revised, 49000)
    assert revised['id'] and revised['id'] != initial['id']
    assert snapshot() == before
    assert call('/cart', token=buyer)['items'][0]['quantity'] == 2
    key = token_hex(12)
    order = submit(revised, revised['total'], 200, key)
    assert submit(revised, revised['total'], 200, key)['id'] == order['id']
    assert order['total'] == revised['total'] and order['items'][0]['unitPrice'] == 49000
    assert snapshot() == (before[0]+1, 4, 1, 1)
    print('Verified 400 to 490 UZS revision, no conflict side effects and exactly one reconfirmed sale.')
