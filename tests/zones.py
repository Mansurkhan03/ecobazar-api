def verify_zones(call, admin, buyer, universal, place):
    path = '/delivery-zones'
    call('/admin' + path, token=buyer, expected=403)
    north = admin(path, 'POST', dict(name='North', code='UZ-N', sortOrder=2, isActive=True), 201)['id']
    south = admin(path, 'POST', dict(name='South', code='UZ-S', sortOrder=1, isActive=True), 201)['id']
    assert [r['id'] for r in call(path)] == [south, north]
    admin(path, 'POST', dict(name='Duplicate', code='UZ-N', sortOrder=0, isActive=True), 422)
    local = admin('/delivery', 'POST', dict(name='Local', deliveryZoneId=north, currency='UZS',
                                           fee=200, enabled=True), 201)['id']
    payload = dict(address='North Company, North Street', delivery=local, payment='cash')
    for zone in (south, None):
        result = call('/checkout/quote', 'POST', dict(payload, deliveryZoneId=zone), buyer)
        assert [d['id'] for d in result['deliveries']] == [universal] and result['id'] is None
    payload.update(deliveryZoneId=north, address='South Company')
    q = call('/checkout/quote', 'POST', payload, buyer)
    assert q['id'] and q['deliveryFee'] == 200 and q['deliveryZoneId'] == north
    call('/checkout/quote', 'POST', dict(payload, deliveryZoneId=999999), buyer, 422)
    call('/me/addresses', 'POST', dict(address='Market', deliveryZoneId=north), buyer, 204)
    assert call('/me', token=buyer)['addresses'][-1]['deliveryZoneId'] == north
    admin(path + '/' + str(north), 'PATCH', dict(isActive=False))
    assert [r['id'] for r in call(path)] == [south]
    call('/checkout/quote', 'POST', payload, buyer, 422)
    place(buyer, q, 'zone-disabled-12345678', 422)
    call('/admin/delivery-zones', 'POST', {}, buyer, 403)
    admin('/delivery', 'POST', dict(name='Unsafe', currency='UZS', fee=50, enabled=True, serviceArea='South'), 422)
    admin('/settings', 'PATCH', dict(storeAddress='Central 17'))
    assert call('/settings')['storeAddress'] == 'Central 17'
    print('Verified delivery zone isolation, saved addresses and placement revalidation.')
    return south
