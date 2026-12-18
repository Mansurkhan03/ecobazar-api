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
    def submit(key=None, expected=201, data=payload):
        return call(request, 'POST', data, buyer, expected, {'Idempotency-Key': key or token_hex(16)})

    def move(entry, step, expected=200, **fields):
        return admin('/returns/'+str(entry['id'])+'/transitions','POST',dict(transition=step,**fields),expected)

    def stock():
        return admin('/products/'+str(pid))['stock']

    def available():
        return call(path, token=buyer)['items'][0]['returnableQuantity']

    def notifications():
        return sum(order['number'] in m['Subject'] and m['Subject'].endswith('return requested')
                   for m in mailbox('messages?limit=100')['messages'])

    def approve(entry):
        move(entry, 'approve', inspectionNotes='Internal')
        move(entry, 'receive', 422, items=[])
        move(entry, 'receive', 422, items=[dict(orderItem=pid, conditionStatus='unknown')])

    call(request, 'POST', payload, buyer, 422)
    for invalid in ['   ', 'x'*129]:
        submit(invalid, 422)
    for lines in [[], [item,item], [dict(item,quantity=0)], [dict(item,orderItem=999999)]]:
        submit(expected=422, data=dict(items=lines))
    submit(expected=409, data=dict(items=[dict(item,quantity=3)]))

    before = stock()
    emails = notifications()
    assert available() == 2
    with ThreadPoolExecutor(2) as pool:
        race = list(pool.map(lambda _: submit(expected=(201, 409)), range(2)))
    rejected, = [r for r in race if 'id' in r]
    conflict, = [r for r in race if 'detail' in r]
    assert 'return' in conflict['detail'] and notifications() == emails+1
    move(rejected, 'receive', 409)
    assert move(rejected, 'reject', inspectionNotes='Private')['status'] == 'rejected'
    assert available() == 2

    key = token_hex(16)
    with ThreadPoolExecutor(4) as pool:
        results = list(pool.map(lambda _: submit(key, (200, 201)), range(4)))
    good = results[0]
    assert all(record == good for record in results)
    assert 'idempotencyKey' not in good
    assert submit(' '+key+' ', 200, dict(items=[dict(item,reason=' Too many ')], customerNotes=' Unopened ')) == good
    for change in [dict(quantity=2), dict(reason='Damaged'), dict(orderItem=999999)]:
        submit(key, 409, dict(payload, items=[dict(item, **change)]))
    submit(key, 409, dict(payload, customerNotes='Opened'))
    call(request, 'POST', payload, other, 404, {'Idempotency-Key': key})
    submit(expected=409)
    assert notifications() == emails+2
    queue = admin('/returns?status=requested&q='+order['number'])
    assert queue['total'] == 1 and queue['items'][0]['id'] == good['id']
    assert 'idempotencyKey' not in queue['items'][0] and available() == 0
    approve(good)
    assert submit(key, 200) == good
    submit(expected=409)
    assert stock() == before and available() == 0
    with ThreadPoolExecutor(2) as pool:
        receipts = list(pool.map(lambda _:move(good,'receive',items=[dict(orderItem=pid,conditionStatus='resellable')]),range(2)))
    assert receipts[0]==receipts[1] and receipts[0]['items'][0]['restockedAt']
    assert stock()==before+1 and available() == 1
    assert move(good,'complete')['completedAt']
    assert submit(key, 200) == good and available() == 1
    submit(expected=409, data=dict(items=[dict(item, quantity=2)]))
    bad = submit()
    approve(bad)
    damaged = move(bad,'receive',items=[dict(orderItem=pid,conditionStatus='damaged')])
    assert damaged['items'][0]['restockedAt'] is None and stock()==before+1
    move(bad,'receive',items=[dict(orderItem=pid,conditionStatus='resellable')])
    assert stock()==before+1 and available() == 0
    submit(expected=409)
    assert notifications() == emails+3
    assert all('inspectionNotes' not in r for r in call(path,token=buyer)['returns'])
    print('Verified same-key return replay, concurrent duplicate rejection, remaining quantities and single emails.')

    def refund(amount, expected=201, key=None, **values):
        body = dict(amount=amount, provider='cod', status='pending', reason='Returned')
        headers = {'Idempotency-Key': key if key is not None else token_hex(16)}
        return call('/admin'+path+'/refunds', 'POST', {**body, **values}, owner, expected, headers)

    def refund_emails():
        return sum(order['number'] in m['Subject'] and 'refund recorded' in m['Subject']
                   for m in mailbox('messages?limit=100')['messages'])

    refund(0, 422)
    refund(47501, 409)
    refund(1, 422, key='   ')
    refund(1, 422, key='x'*129)
    refund(1, 422, currency='USD')
    refund(1, 422, provider='payme')
    refund(1, 422, returnId=rejected['id'])
    start = len(admin(path)['refunds'])
    logs = admin('/audit-logs?limit=1')['total']
    emails = refund_emails()
    key = token_hex(64)

    with ThreadPoolExecutor(4) as pool:
        results = list(pool.map(lambda _: refund(15000, (201, 200), key, returnId=good['id']), range(4)))
    pending = results[0]
    assert all(record == pending for record in results)
    assert pending == refund(15000, 200, ' '+key+' ', returnId=good['id'], currency='UZS', reason=' Returned ')
    for change in [dict(reason='Changed'), dict(provider='manual'), dict(returnId=bad['id']),
                   dict(status='completed'), dict(providerRefundId='different')]:
        refund(15000, 409, key, **{'returnId': good['id'], **change})
    refund(15001, 409, key, returnId=good['id'])
    refund(15000, 409, returnId=good['id'])
    refund(32501, 409)
    assert len(admin(path)['refunds']) == start+1 and admin(path)['remainingRefundable'] == 32500
    assert admin('/audit-logs?limit=1')['total'] == logs+1 and refund_emails() == emails+1
    assert admin(f"/audit-logs?action=refund.created&entityType=refund&entityId={pending['id']}")['total'] == 1
    endpoint = '/refunds/'+str(pending['id'])
    assert admin(endpoint, 'PATCH', dict(status='completed', providerRefundId='cash-receipt'))['completedAt']
    assert pending == refund(15000, 200, key, returnId=good['id'])
    admin(endpoint, 'PATCH', dict(status='failed'), 409)
    refund(1, 409, returnId=good['id'], provider='manual')
    assert admin(path)['remainingRefundable'] == 32500

    manual = refund(5000, key='manual-refund', provider='manual')
    refund(5000, 409, provider='manual')
    admin('/refunds/'+str(manual['id']), 'PATCH', dict(status='failed'))
    assert manual == refund(5000, 200, key='manual-refund', provider='manual')
    with ThreadPoolExecutor(2) as pool:
        race = list(pool.map(lambda i: refund(20000, (201, 409), reason=f'Claim {i}'), range(2)))
    reserved, = [result for result in race if 'id' in result]
    assert admin(path)['remainingRefundable'] == 12500
    admin('/refunds/'+str(reserved['id']), 'PATCH', dict(status='failed'))
    failed = refund(32500, returnId=bad['id'])
    admin('/refunds/'+str(failed['id']), 'PATCH', dict(status='failed'))
    refund(32500, provider='manual', status='completed', returnId=bad['id'])
    refund(1, 409)
    detail = admin(path)
    assert detail['paid'] == detail['refunded'] == 47500 and detail['remainingRefundable'] == 0
    assert len(detail['refunds']) == start+5 and detail['refunds'][0]['createdBy']
    assert all('createdBy' not in r for r in call(path, token=buyer)['refunds'])
    assert all(not {'requestKey', 'fingerprint', 'idempotencyKey'}.intersection(r) for r in detail['refunds'])
    print('Verified refund replays, single audit and email, linked return guards and concurrent reservations.')
    assert stock()==before+1
    subjects=[m['Subject'] for m in mailbox('messages?limit=100')['messages'] if order['number'] in m['Subject']]
    for text in ['return requested','return approved','return rejected','refund recorded']:
        assert any(text in s for s in subjects),text
    print('Verified ownership, quantity limits, concurrent inspection, damaged inventory, refund balances and mail.')
