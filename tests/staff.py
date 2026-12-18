import json
import subprocess
from datetime import datetime, timezone


def verify_staff(call, admin, owner, customer, login, tag, pid, oid, password, compose):
    me = call('/me', token=owner)
    assert all(me['capabilities'].values())
    admin(f"/staff/{me['id']}/roles", 'PATCH', dict(roles=[]), 422)
    email = f'customer-staff{tag}@example.test'
    old = customer('staff'+tag)
    uid = admin('/staff?email='+email)['items'][0]['id']
    path = f'/staff/{uid}/roles'
    admin(path, 'PATCH', dict(roles=['ROLE_UNKNOWN']), 422)

    def assign(role):
        admin(path, 'PATCH', dict(roles=['ROLE_'+role+'_MANAGER']), 204)
        return login(email)

    cat = assign('CATALOG')
    call('/me', token=old, expected=401)
    assert call('/me', token=cat)['capabilities']['catalog']
    product = f'/admin/products/{pid}'
    order = f'/admin/orders/{oid}'
    call(order+'/refunds', 'POST', {}, cat, 403)
    call('/admin/settings', 'PATCH', {}, cat, 403)
    call('/admin/analytics', token=cat, expected=403)
    call('/admin/audit-logs', token=cat, expected=403)
    call('/admin/staff', token=cat, expected=403)
    call('/admin'+path, 'PATCH', dict(roles=['ROLE_ADMIN']), cat, 403)
    price = call(product, token=cat)['price']
    call(product, 'PATCH', dict(price=price+1, description=password), cat)
    variant = call(product+'/variants', token=cat)[0]
    stock = f"/admin/variants/{variant['id']}/adjust-stock"
    key = {'Idempotency-Key': 'catalog-'+tag}
    adjustment = dict(quantityDelta=1,reason='manual_restock',note=password)
    call(stock, 'POST', adjustment, cat, extra=key)
    call(stock, 'POST', adjustment, owner, 409, key)
    ops = assign('ORDER')
    call(product, 'PATCH', dict(price=1), ops, 403)
    assert 'transactions' not in call(order, token=ops)
    call('/admin/customers', token=ops)
    call('/admin/returns', token=ops)
    call(order+'/refunds', 'POST', {}, ops, 403)
    finance = assign('FINANCE')
    call('/admin/analytics', token=finance, expected=403)
    call(stock, 'POST', {}, finance, 403)
    call(order+'/transitions', 'POST', {}, finance, 403)
    assert 'transactions' in call(order, token=finance)
    replay = call(order+'/refunds', 'POST', dict(reason='Returned', amount=5000, provider='manual', status='pending'),
                  finance, 200, {'Idempotency-Key':'manual-refund'})
    assert replay['createdBy'] == me['id'] and replay['status'] == 'pending'
    call('/admin/promo-codes', token=finance)
    call('/admin/returns', token=finance, expected=403)

    def logs(action, filters=''):
        return call('/admin/audit-logs?limit=100&action='+action+filters, token=finance)['items']

    today = datetime.now(timezone.utc).date().isoformat()
    entry = logs('product.price_updated', f'&actor={email}&entityType=product&entityId={pid}&from={today}&to={today}')[0]
    assert entry['actor']['roles']==['ROLE_CATALOG_MANAGER','ROLE_USER']
    assert entry['changes']['before']['price']==price and entry['changes']['after']['price']==price+1
    diff = logs('variant.stock_adjusted', f'&actor={uid}')[0]['changes']
    assert diff['before']['stockQuantity']==variant['stockQuantity']
    assert diff['after']['stockQuantity']==variant['stockQuantity']+1
    diff = logs('order.status_changed', f'&entityId={oid}')[0]['changes']
    assert diff['before']['status']=='shipped' and diff['after']['status']=='delivered'
    diff = logs('refund.completed')[0]['changes']
    assert diff['before']['status']=='pending' and diff['after']['status']=='completed'
    assert logs('refund.created')[0]['changes']['before']['amount'] is None
    for action in ['order.tracking_updated','admin.role_updated','promo.created','promo.updated',
                   'return.inspected','return.approved','return.rejected','store_settings.updated']:
        assert logs(action),action
    first = admin('/audit-logs?limit=1')
    assert first['total']>1 and first['items'][0]['id']>admin('/audit-logs?limit=1&page=2')['items'][0]['id']
    for i in range(0, first['total'], 100):
        raw=json.dumps(admin(f'/audit-logs?limit=100&page={i//100+1}'))
        assert all(s not in raw for s in [password,cat,owner,'requestKey','password','token','fingerprint'])
    for statement in ['UPDATE shop_audit_log SET action=action LIMIT 1','DELETE FROM shop_audit_log LIMIT 1']:
        result=subprocess.run(compose+['exec','-T','db','sh','-c',
            'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE" -e "$1"',
            'sh', statement], capture_output=True)
        assert result.returncode and b'Audit history is immutable' in result.stderr
    admin(path, 'PATCH', dict(roles=[]), 204)
    call('/admin/audit-logs', token=finance, expected=401)
    call('/admin/orders', token=login(email), expected=403)
    for command in ['add-to','delete-from']:
        subprocess.run(compose+['exec','-T','-u','www-data','php','bin/console',f'ask:roles:{command}-user'],
                       input=f'{uid}\nROLE_CATALOG_MANAGER\n', text=True, check=True, capture_output=True, timeout=15)
    assert admin(f'/audit-logs?actor=0&action=admin.role_updated&entityId={uid}')['total']==2
    print('Verified staff permissions, revocation, self-protection, audit diffs, redaction and append-only storage.')
