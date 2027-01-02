from concurrent.futures import ThreadPoolExecutor
from secrets import token_hex
from time import time


def verify_promos(call, admin, owner, buyer, other, pid, delivery):
    path = '/promo-codes'
    call('/admin'+path, token=buyer, expected=403)
    fields = dict(code='  first ', discountType='percentage', discountValue=10)
    promo = admin(path, 'POST', fields, 201)
    assert promo['code'] == 'FIRST' and promo['usedCount'] == 0
    from homepage import verify_homepage
    verify_homepage(call, admin, buyer, promo, pid)
    admin(path, 'POST', dict(fields, code='FiRsT'), 409)
    item = path+'/'+str(promo['id'])
    assert admin(path)['total'] >= 1
    admin(item, 'PATCH', dict(discountValue=101), 422)
    admin(item, 'PATCH', dict(usedCount=4), 422)
    admin('/products/'+str(pid), 'PATCH', dict(stock=6))
    for token in [buyer, other]:
        call('/cart/items/'+str(pid), 'PUT', dict(quantity=1), token)

    def preview(code=' first ', token=buyer, expected=200, **extra):
        return call('/checkout/quote', 'POST', dict(address='Market Street', delivery=delivery['id'],
                    payment='cash', promoCode=code, **extra), token, expected)

    def submit(token, q, key, status=200, code='first'):
        return call('/orders', 'POST', dict(quoteId=q['id'], promoCode=code), token, status, {'Idempotency-Key':key})

    preview(discountAmount=123, expected=422)
    assert preview('missing', expected=422)['code']=='promo_invalid'
    now = int(time())
    for field, value, reason in [('isActive',False,'inactive'), ('startsAt',now+600,'not_started'),
                                  ('expiresAt',now-5,'expired'), ('minCartTotal',21501,'minimum')]:
        admin(item,'PATCH',{field:value})
        assert preview(expected=422)['code']=='promo_'+reason
        admin(item,'PATCH',{field:True if field=='isActive' else None})
    assert preview()['discountAmount']==2150
    admin(item,'PATCH',dict(maxDiscountAmount=1000))
    assert preview()['total']==25000
    admin(item,'PATCH',dict(maxDiscountAmount=None, discountType='fixed_amount', discountValue=30000))
    assert preview()['total']==4500
    admin(item,'PATCH',dict(discountValue=1250))
    stale=preview()
    assert stale['total']==24750
    admin(item, 'PATCH', dict(expiresAt=now-5))
    assert submit(buyer, stale, token_hex(12), 422)['code'] == 'promo_expired'
    assert admin(item)['usedCount'] == 0
    admin(item, 'PATCH', dict(expiresAt=None))
    admin(item,'DELETE',expected=204)
    assert submit(buyer,stale,token_hex(12),422)['code']=='promo_inactive'
    admin(item,'PATCH',dict(isActive=True, discountType='percentage',discountValue=10,perCustomerLimit=1))
    submit(buyer,stale,token_hex(12),409)
    q=preview()
    submit(buyer,q,token_hex(12),409,'different')
    key=token_hex(12)
    order=submit(buyer,q,key)
    assert submit(buyer,q,key)['id']==order['id']
    assert admin(item)['usedCount']==1
    admin(item,'PATCH',dict(code='RENAMED',discountValue=1))
    call('/cart/items/'+str(pid),'PUT',dict(quantity=1),buyer)
    assert preview('renamed',expected=422)['code']=='promo_customer_limit'
    detail='/orders/'+str(order['id'])
    info=call(detail,token=buyer)
    assert (info['promoCode'],info['subtotalBeforeDiscount'],info['discountAmount'],info['total'])==('FIRST',21500,2150,23850)
    for step in ['pack','ship','deliver']:
        info=admin(detail+'/transitions','POST',dict(version=info['version'],transition=step))
    assert admin(detail)['remainingRefundable']==23850
    call('/admin'+detail+'/refunds','POST',dict(amount=23851,provider='cod',status='pending',reason='Too much'),
         owner,409,{'Idempotency-Key':token_hex(12)})
    call('/admin'+detail+'/refunds','POST',dict(amount=5000,provider='manual',status='pending',reason='Returned'),
         owner,409,{'Idempotency-Key':'manual-refund'})
    assert admin(detail)['remainingRefundable']==23850
    race=admin(path,'POST',dict(fields,code='last',usageLimit=1),201)
    quotes=[(token,preview('last',token)) for token in [buyer,other]]

    def compete(pair):
        token,candidate=pair
        try:
            return submit(token,candidate,token_hex(12),code='last')['id']
        except AssertionError as error:
            assert error.args[0][2]==422 and b'promo_exhausted' in error.args[0][3],error
            return None

    with ThreadPoolExecutor(2) as pool:
        assert len([v for v in pool.map(compete,quotes) if v])==1
    assert admin(path+'/'+str(race['id']))['usedCount']==1
    print('Verified promo rules, snapshots, COD collection, refund ceiling and concurrent redemption.')
