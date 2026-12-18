"""Payme sandbox contract against real HTTP, MariaDB and Mailpit."""
import base64
import concurrent.futures
import secrets
import time


def verify_payme(call, admin, buyer, pid, delivery, place, check_notifications, owner):
    def rpc(method, params, error=None, key='isolated-payme-test-key'):
        auth = base64.b64encode(('Paycom:'+key).encode()).decode()
        body = dict(jsonrpc='2.0', id=123, method=method, params=params)
        reply = call('/payments/payme/webhook', 'POST', body, extra={'Authorization':'Basic '+auth})
        assert reply['id'] == 123 and reply['jsonrpc'] == '2.0', reply
        if error is not None:
            assert reply['error']['code'] == error and 'result' not in reply, reply
            return
        return reply['result']

    def stock():
        return call('/products/'+str(pid))['stock']

    admin('/settings','PATCH',{'paymentMethods':['cash','payme']})
    call('/cart/items/'+str(pid),'PUT',{'quantity':1},buyer)
    admin('/promo-codes','POST',dict(code='PAY1000',discountType='fixed_amount',discountValue=1000),201)
    quote = call('/checkout/quote','POST',dict(address='Payme street',delivery=delivery['id'],payment='payme',promoCode='PAY1000'),buyer)
    assert {p['id'] for p in quote['payments']} == {'payme','cash'}
    order = place(buyer,quote,secrets.token_hex(12))
    assert stock() == 0 and order['paymentTestMode']
    url = order['paymentUrl']
    prefix = 'https://test.paycom.uz/'
    assert url.startswith(prefix)
    oid = str(order['id'])
    path = '/orders/'+oid
    params = base64.b64decode(url[len(prefix):], validate=True).decode()
    assert params == f'm=sandbox-shop;ac.order_id={oid};a=25000;c=http://127.0.0.1:18511/orders/{oid}', params
    admin(path+'/transitions','POST',dict(transition='pack',version=1),409)
    check = dict(amount=25000, account=dict(order_id=oid))
    rpc('CheckPerformTransaction',check,-32504,key='wrong')
    rpc('CheckPerformTransaction',dict(check,amount=26000),-31001)
    rpc('CheckPerformTransaction',dict(check,amount='25000'),-31001)
    rpc('CheckPerformTransaction',dict(check,currency='USD'),-31050)
    rpc('CheckPerformTransaction',dict(check,account=dict(order_id='999999')),-31050)
    assert rpc('CheckPerformTransaction',check)['allow']
    rpc('CheckTransaction',dict(id='123'),-32600)
    rpc('CheckTransaction',dict(id=secrets.token_hex(12)),-31003)
    start = int(time.time()*1000)
    attempt = dict(check,id=secrets.token_hex(12),time=start)
    rpc('CreateTransaction',dict(attempt,amount=1),-31001)
    created = rpc('CreateTransaction',attempt)
    assert created['state'] == 1 and rpc('CreateTransaction',attempt) == created
    rpc('CreateTransaction',dict(attempt,id=secrets.token_hex(12)),-31008)
    rpc('CreateTransaction',dict(attempt,time=start+1),-31008)
    cancel = dict(id=attempt['id'],reason=3)
    first = rpc('CancelTransaction',cancel)
    assert first['state'] == -1 and first == rpc('CancelTransaction',cancel)
    rpc('PerformTransaction',dict(id=attempt['id']),-31008)
    assert call(path,token=buyer)['paymentUrl'] == url
    retry = dict(attempt,id=secrets.token_hex(12),time=start+1)
    assert rpc('CreateTransaction',retry)['state'] == 1
    ref = dict(id=retry['id'])
    rpc('PerformTransaction',dict(ref,currency='USD'),-31050)
    with concurrent.futures.ThreadPoolExecutor(2) as pool:
        paid = list(pool.map(lambda _:rpc('PerformTransaction',ref),range(2)))
    assert paid[0] == paid[1] and paid[0]['state'] == 2 and paid[0]['perform_time'] > 0
    assert rpc('CheckTransaction',ref)['perform_time'] == paid[0]['perform_time']
    rpc('CheckPerformTransaction',check,-31050)
    receipt = call(path,token=buyer)
    assert receipt['paymentStatus'] == 'paid' and receipt['version'] == 2 and not receipt['paymentUrl']
    assert 'transactions' not in receipt and stock() == 0 and admin('/analytics')['revenue'] == 72500
    check_notifications(order,['placed','paid'])
    admin(path+'/transitions','POST',dict(transition='cancel',version=2),409)
    refund = dict(ref,reason=5)
    reversal = rpc('CancelTransaction',refund)
    assert reversal['state'] == -2 and reversal == rpc('CancelTransaction',refund)
    rpc('PerformTransaction',ref,-31008)
    assert stock() == 1 and admin('/analytics')['revenue'] == 47500
    detail = admin(path)
    assert detail['paymentStatus'] == 'refunded' and detail['status'] == 'cancelled'
    assert [t['state'] for t in detail['transactions']] == [-2,-1]
    assert detail['transactions'][0]['providerTransactionId'] == ref['id']
    statement = rpc('GetStatement',{'from':start,'to':start+1})['transactions']
    assert [t['id'] for t in statement] == [attempt['id'],retry['id']]
    assert statement[1]['reason'] == 5 and statement[1]['account'] == check['account']
    assert not rpc('GetStatement',{'from':start+2,'to':start+3})['transactions']
    call('/cart/items/'+str(pid),'PUT',{'quantity':1},buyer)
    quote = call('/checkout/quote','POST',dict(address='Payme street',delivery=delivery['id'],payment='payme'),buyer)
    shipped = place(buyer,quote,secrets.token_hex(12))
    shipment = '/orders/'+str(shipped['id'])
    current = dict(attempt,amount=26000,id=secrets.token_hex(12),time=int(time.time()*1000),account={'order_id':str(shipped['id'])})
    rpc('CreateTransaction',dict(current,time=current['time']-43201000),-31008)
    rpc('CreateTransaction',current)
    tx = dict(id=current['id'])
    completed = rpc('PerformTransaction',tx)
    shipment_order = admin(shipment)
    collected = shipment_order['collected']
    for step in ['pack','ship','deliver']:
        shipment_order = admin(shipment+'/transitions','POST',dict(transition=step,version=shipment_order['version']))
        assert shipment_order['paymentStatus'] == 'paid' and shipment_order['collected'] == collected
    rpc('CancelTransaction',dict(tx,reason=5),-31007)
    assert rpc('PerformTransaction',tx) == completed
    assert admin('/analytics')['revenue'] == 73500 and stock() == 0
    check_notifications(shipped,['placed','paid','shipped','delivered'])
    refund=dict(amount=26000,provider='payme',reason='Refunded externally',status='completed')
    call('/admin'+shipment+'/refunds','POST',refund,owner,422,{'Idempotency-Key':'missing-ref'})
    refund['providerRefundId']='external-'+tx['id']
    record=call('/admin'+shipment+'/refunds','POST',refund,owner,201,{'Idempotency-Key':'payme-ref'})
    assert record == call('/admin'+shipment+'/refunds','POST',refund,owner,200,{'Idempotency-Key':'payme-ref'})
    assert record['paymentTransactionId']==int(completed['transaction'])
    assert rpc('CheckTransaction',tx)['state']==2 and admin(shipment)['remainingRefundable']==0
    admin('/settings','PATCH',{'paymentMethods':['cash']})
    print('Verified Payme checkout, authentication, duplicate payments, retries, reversals and statements.')
