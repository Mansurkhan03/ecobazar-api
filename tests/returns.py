from concurrent.futures import ThreadPoolExecutor
from secrets import token_hex


def verify_returns(call, admin, owner, buyer, other, order, pid, mailbox):
    path = '/orders/' + str(order['id'])
    request = path + '/returns'
    item = dict(orderItem=pid, quantity=1, reason='Too many')
    payload = dict(items=[item], customerNotes='Unopened')
    call(request, 'POST', payload, expected=401)
    call(request, 'POST', payload, other, 404)
    call('/admin/returns', token=buyer, expected=403)
    for lines in [[], [item,item], [dict(item,quantity=0)], [dict(item,quantity=3)], [dict(item,orderItem=999999)]]:
        call(request, 'POST', dict(items=lines), buyer, 422)

    def submit():
        return call(request, 'POST', payload, buyer, 201)

    def move(entry, step, expected=200, **fields):
        return admin('/returns/'+str(entry['id'])+'/transitions','POST',dict(transition=step,**fields),expected)

    def stock():
        return admin('/products/'+str(pid))['stock']

    rejected = submit()
    move(rejected,'receive',409)
    assert move(rejected,'reject',inspectionNotes='Private')['status']=='rejected'
    good = submit()
    bad = submit()
    call(request,'POST',payload,buyer,422)
    assert admin('/returns?status=requested&q='+order['number'])['total']==2
    assert call(path,token=buyer)['items'][0]['returnableQuantity']==0
    before = stock()
    for entry in [good,bad]:
        move(entry,'approve',inspectionNotes='Internal')
        move(entry,'receive',422,items=[])
        move(entry,'receive',422,items=[dict(orderItem=pid,conditionStatus='unknown')])
    assert stock()==before
    with ThreadPoolExecutor(2) as pool:
        receipts = list(pool.map(lambda _:move(good,'receive',items=[dict(orderItem=pid,conditionStatus='resellable')]),range(2)))
    assert receipts[0]==receipts[1] and receipts[0]['items'][0]['restockedAt']
    assert stock()==before+1
    assert move(good,'complete')['completedAt']
    damaged = move(bad,'receive',items=[dict(orderItem=pid,conditionStatus='damaged')])
    assert damaged['items'][0]['restockedAt'] is None and stock()==before+1
    move(bad,'receive',items=[dict(orderItem=pid,conditionStatus='resellable')])
    assert stock()==before+1
    assert all('inspectionNotes' not in r for r in call(path,token=buyer)['returns'])

    def refund(amount, expected=201, key=None, **values):
        body=dict(amount=amount,provider='cod',status='pending',reason='Returned')
        return call('/admin'+path+'/refunds','POST',{**body,**values},owner,expected,{'Idempotency-Key':key or token_hex(16)})

    refund(0,422)
    refund(47501,422)
    refund(1,422,currency='USD')
    refund(1,422,provider='payme')
    refund(1,422,returnId=rejected['id'])
    key = token_hex(16)
    pending=refund(25000,key=key,returnId=good['id'])
    assert pending==refund(25000,key=key,returnId=good['id'])
    refund(25001,409,key=key)
    refund(22501,422)
    endpoint='/refunds/'+str(pending['id'])
    assert admin(endpoint,'PATCH',dict(status='completed'))['completedAt']
    admin(endpoint,'PATCH',dict(status='failed'),409)
    failed=refund(22500)
    admin('/refunds/'+str(failed['id']),'PATCH',dict(status='failed'))
    refund(22500,provider='manual',status='completed')
    refund(1,422)
    detail=admin(path)
    assert detail['paid']==detail['refunded']==47500 and detail['remainingRefundable']==0
    assert len(detail['refunds'])==3 and detail['refunds'][0]['createdBy']
    assert all('createdBy' not in r for r in call(path,token=buyer)['refunds'])
    assert stock()==before+1
    subjects=[m['Subject'] for m in mailbox('messages?limit=100')['messages'] if order['number'] in m['Subject']]
    for text in ['return requested','return approved','return rejected','refund recorded']:
        assert any(text in s for s in subjects),text
    print('Verified ownership, quantity limits, concurrent inspection, damaged inventory, refund balances and mail.')
