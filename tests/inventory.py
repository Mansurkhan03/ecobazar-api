from secrets import token_hex
from datetime import datetime, timezone


def verify_inventory(call, admin, buyer, pid, quote, place):
    variants = f'/products/{pid}/variants'
    primary, = admin(variants)
    assert primary['stockQuantity'] == 1
    ledger = '/inventory/movements'
    restock, = admin(ledger+f'?productId={pid}&reason=return_restock')['items']
    assert restock['orderId']
    assert (restock['stockBefore'], restock['stockAfter']) == (0, 1)
    admin('/variants/'+str(primary['id']), 'PATCH', dict(label='1 kg', lowStockThreshold=0))
    option = dict(sku='APPLE-500G', label='500 g', price=13500, stockQuantity=2, lowStockThreshold=2)
    vid = admin(variants,'POST',option,201)['id']
    admin(variants,'POST',dict(option,sku='apple-500g'),422)
    path = f'/variants/{vid}'
    low = '/inventory/low-stock'
    call('/admin'+low, token=buyer, expected=403)
    assert [r['id'] for r in admin(low)['items']] == [vid]
    cart = f'/cart/items/{pid}'
    call(cart,'PUT',dict(quantity=1),buyer)
    lines = call(cart,'PUT',dict(quantity=1,variantId=vid),buyer)['items']
    assert len(lines)==2 and lines[-1]['sku']==option['sku']
    q = quote(buyer)
    assert sorted(i['price'] for i in q['items']) == [13500,21500]
    order = place(buyer,q,token_hex(12))
    assert all(item.get('imageUrl') for item in q['items'])
    assert [{k: v for k, v in item.items() if k != 'imageUrl'} for item in q['items']] == order['items']
    assert [v['stockQuantity'] for v in admin(variants)] == [0,1]
    admin(path,'PATCH',dict(sku='UPDATED',label='New',isActive=False))
    summary = next(o for o in call('/orders', token=buyer)['items'] if o['id'] == order['id'])
    assert summary['items'] == [{k: i[k] for k in ('name', 'quantity', 'variantLabel')} for i in order['items']]
    assert sorted(i['variantLabel'] for i in summary['items']) == ['1 kg', '500 g']
    line = next(i for i in call('/orders/'+str(order['id']),token=buyer)['items'] if i['variantId']==vid)
    assert (line['sku'],line['variantLabel'],line['price'])==('APPLE-500G','500 g',13500)
    assert [r['id'] for r in admin(low)['items']] == [primary['id']]
    admin('/orders/'+str(order['id'])+'/transitions','POST',dict(transition='cancel',version=order['version']))
    change = path+'/adjust-stock'
    admin(change,'POST',dict(quantityDelta=-3,reason='manual_adjustment'),422,{'Idempotency-Key':token_hex(16)})
    admin(change,'POST',dict(quantityDelta=3,reason='manual_adjustment',note='stocktake'),extra={'Idempotency-Key':token_hex(16)})
    assert [v['stockQuantity'] for v in admin(variants)] == [1,5]
    today = datetime.now(timezone.utc).date()
    history = admin(ledger+f'?variantId={vid}&from={today}&to={today}')['items']
    assert [(m['reason'],m['stockBefore'],m['quantityDelta'],m['stockAfter']) for m in reversed(history)] == [
        ('initial_stock',0,2,2),('sale',2,-1,1),('order_cancellation',1,1,2),('manual_adjustment',2,3,5)]
    assert history[0]['createdBy'] and history[0]['note']=='stocktake'
    assert admin(ledger+'?sku=APPLE-500G&reason=sale')['items'][0]['referenceId']==order['id']
    print('Verified SKU uniqueness, variant cart, snapshots, low stock and ledger balances.')


def verify_catalog_offers(call, admin, category):
    def create(name, price, stock):
        return admin('/products', 'POST', dict(name='OfferProbe ' + name, categoryId=category,
                     description='Price check', currency='UZS', price=price, stock=stock,
                     unit='kg', published=True), 201)['id']

    pid = create('Packs', 100, 0)
    variants = f'/products/{pid}/variants'
    for sku, price, active in [('OLD', 120, False), ('BOX', 500, True), ('BAG', 300, True)]:
        admin(variants, 'POST', dict(sku='PROBE-' + sku, label=sku, price=price,
              stockQuantity=2, isActive=active, sortOrder=0 if not active else 1), 201)
    sold = create('Sold', 50, 0)
    others = [create(str(i), 400, 1) for i in range(12)]
    path = '/products?q=OfferProbe&sort=price&page='
    first, second = [call(path + str(page)) for page in (1, 2)]
    assert first['total'] == second['total'] == 14
    assert [p['id'] for p in first['items']] == others
    assert [p['id'] for p in second['items']] == [pid, sold]
    unavailable = second['items'][1]
    assert unavailable['stock'] == 0 and unavailable['price'] == 50
    assert unavailable['reviews'] == [] and unavailable['rating'] is None and unavailable['images'] == []
    for item in (second['items'][0], call(f'/products/{pid}')):
        assert (item['price'], item['stock'], item['sku']) == (500, 2, 'PROBE-BOX'), item
        assert item['variantId'] == item['variants'][1]['id']
    filtered = '/products?q=offerprobe&inStock=1&sort=price'
    assert call(filtered)['total'] == 13
    assert call(filtered + '&page=2')['items'][0]['id'] == pid
    assert call(filtered + '&maxPrice=120')['total'] == 0
    bag = call(filtered + '&minPrice=300&maxPrice=300')
    assert bag['total'] == 1 and bag['items'][0]['sku'] == 'PROBE-BAG'
    assert [v['price'] for v in bag['items'][0]['variants']] == [300]
    assert call(filtered + '&category=Missing&minPrice=300')['total'] == 0
    assert call(filtered + '&maxPrice=400')['items'][0]['id'] == pid
    assert call(filtered + '&minPrice=500')['total'] == 1
    for invalid in ['minPrice=-1', 'maxPrice=1.5', 'minPrice=400&maxPrice=300', 'inStock=no', 'minRating=6', 'facets=2']:
        call('/products?' + invalid, expected=422)
    latest = create('Newest', 1, 2)
    sections = call('/homepage')['sections']
    assert sections['new'][0]['id'] == latest
    assert sections['affordable'][0]['price'] == 1
    assert latest in [p['id'] for p in sections['affordable']]
    assert all(p['stock'] > 0 and p['id'] != sold for p in sections['affordable'])
    admin('/products/'+str(pid), 'PATCH', dict(tags=' Seasonal, Red,red'))
    admin('/products/'+str(latest), 'PATCH', dict(tags='red'))
    related = call('/products?relatedTo='+str(pid))['items']
    assert related[0]['id']==latest and len(related)==4
    assert all(p['id'] not in (pid,sold) for p in related)
    print('Verified public variant price, stable pagination and sold-out ordering.')
