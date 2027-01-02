"""Run against an isolated local test stack. Creates unique fixtures."""
from reorder import verify_reorder
from catalog_queries import verify_catalog_queries
from sitemap import verify_sitemap
from checkout_history import verify_checkout_history
from stock_retry import create_stock_fixture, verify_stock_retry
from payme import verify_payme
from returns import verify_returns
import base64
import concurrent.futures
import http.cookiejar
import json
import os
import secrets
import re
import subprocess
import urllib.error
import urllib.request
from urllib.parse import urlparse

root = os.environ['SHOP_TEST_URL'].rstrip('/')
assert urlparse(root).hostname in ('localhost', '127.0.0.1')
tag = secrets.token_hex(5)
password = secrets.token_urlsafe(24)
admin_email = f'owner-{tag}@example.test'
compose = ['bin/compose', '-p', os.environ['SHOP_TEST_PROJECT']]
assert compose[-1].startswith('ecobazar-test')
subprocess.run(compose + ['exec', '-T', '-u', 'www-data', 'php', 'bin/console',
                          'shop:create-admin', admin_email], input=password+'\n', text=True,
               stdout=subprocess.DEVNULL, check=True)
contracts = [] if os.environ.get('SHOP_TEST_CONTRACTS') == '1' else None

def call(path, method='GET', data=None, token=None, expected=200, extra=None, client=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json', **(extra or {})}
    if token:
        headers['Authorization'] = 'Bearer '+token
    req = urllib.request.Request(root+path, data=json.dumps(data).encode() if data is not None else None,
                                 method=method, headers=headers)
    try:
        result = (client or urllib.request.build_opener()).open(req, timeout=20)
    except urllib.error.HTTPError as exc:
        result = exc
    raw = result.read()
    statuses = expected if isinstance(expected, tuple) else (expected,)
    assert result.status in statuses, (method, path, result.status, raw[:240])
    body = json.loads(raw) if raw and raw != b'null' else None
    if contracts is not None and path.startswith(('/categories', '/homepage', '/checkout/quote', '/orders', '/products', '/admin/')):
        route = re.sub(r'/[0-9]+(?=/|$)', '/{id}', urlparse(path).path)
        contracts.append([route, method.lower(), result.status, body])
    return body
def login(email, client=None):
    return call('/auth/login', 'POST', {'email':email,'password':password},client=client)['token']
def customer(tag,client=None):
    email=f'customer-{tag}@example.test'
    call('/auth/register','POST',{'email':email,'password':password},expected=201)
    return login(email,client)
def mailbox(path):
    command = compose + ['exec','-T','php','php','-r',
                        'echo file_get_contents("http://mailpit:8025/api/v1/".$argv[1]);',path]
    return json.loads(subprocess.check_output(command))

def check_notifications(receipt, statuses):
    messages = mailbox('messages')['messages']
    matches = [m for m in messages if receipt['number'] in m['Subject']]
    assert len(matches) == len(statuses)
    for status in statuses:
        entry = next(m for m in matches if m['Subject'].endswith(status))
        assert [r['Address'] for r in entry['To']] == [f'customer-{tag}@example.test']
        body = mailbox('message/'+entry['ID'])['Text']
        assert all(value in body for value in (receipt['number'], status, receipt['orderUrl']))
        if status == 'placed':
            major, minor = divmod(receipt['total'], 100)
            assert f'Order total: {major}.{minor:02d} UZS' in body, body
            if receipt['payment'] == 'cash':
                assert 'Cash on Delivery (COD) confirmed' in body and 'pay the courier' in body
            else:
                assert 'Payme selected' in body and 'COD' not in body
        if status == 'delivered':
            assert re.search(r'Delivered at \d{4}-\d\d-\d\d \d\d:\d\d:\d\d UTC', body), body

for language, expected_message in [
    ('uz-UZ', 'Noto‘g‘ri qiymat kiritildi.'),
    ('ru-RU, en;q=0.8', 'Указано неверное значение.'),
    ('en', 'Invalid value for email.'),
    ('de', 'Invalid value for email.'),
]:
    failure = call('/auth/register', 'POST', {'email': 'invalid'}, expected=422,
                   extra={'Accept-Language': language})
    assert failure['detail'] == expected_message, failure
    assert failure['violations'] == [{'propertyPath': 'email', 'message': expected_message}]
print('Verified localized errors, validation paths and English fallback.')

call("/metrics", expected=403)
metrics_header = {"X-Metrics-Token":"isolated-test-token"}
baseline = call("/metrics", extra=metrics_header)
assert baseline["database"] and baseline["mailer"]
call("/orders", "POST", {}, expected=401)
counters = call("/metrics", extra=metrics_header)["checkout"]
assert counters["failures"] == baseline["checkout"]["failures"] + 1
assert counters["rate"] == counters["failures"] / counters["attempts"]
owner=login(admin_email)
assert 'ROLE_ADMIN' in call('/me',token=owner)['roles']
def admin(path,method='GET',data=None,expected=200,extra=None):
    return call('/admin'+path,method,data,owner,expected,extra)
call('/admin/settings',expected=401)
settings=admin('/settings')
assert settings['currency']=='UZS' and settings['paymentMethods']==['cash']
assert settings['availablePaymentMethods']==[{'id':'cash','name':'Cash on delivery'},{'id':'payme','name':'Payme'}]
category=admin('/categories','POST',{'name':'Fruit '+tag,'visible':True},201)
product=admin('/products','POST',{'name':'Apples '+tag,'categoryId':category['id'],'description':'Fresh','currency':'UZS','price':21500,'stock':3,'unit':'kg','published':True},201)
pid=product['id']
verify_sitemap(root, admin, category, product)
assert call('/products?q=Apples&sort=price')['items'][0]['id']==pid
boundary = 'ecobazar' + tag
pixel = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNg+M8AAAICAQB7CYF4AAAAAElFTkSuQmCC')
body = (f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="fixture.png"\r\nContent-Type: image/png\r\n\r\n'.encode()
        + pixel + f'\r\n--{boundary}--\r\n'.encode())
upload = urllib.request.Request(root+'/admin/media', data=body,
    headers={'Authorization':'Bearer '+owner,'Content-Type':'multipart/form-data; boundary='+boundary})
with urllib.request.urlopen(upload) as response:
    media=json.load(response)
admin('/products/'+str(pid),'PATCH',{'imageIds':[media['id']]})
url=call('/products/'+str(pid))['images'][0]
assert urllib.request.urlopen(url).read()[8:12]==b'WEBP'
assert 'imageSources' not in call('/products/'+str(pid))
large = subprocess.check_output(compose + ['exec','-T','php','php','-r',
    'imagepng(imagecreatetruecolor(800,500));'])
second = urllib.request.Request(root+'/admin/media', data=body.replace(pixel,large),
    headers={'Authorization':'Bearer '+owner,'Content-Type':'multipart/form-data; boundary='+boundary})
with urllib.request.urlopen(second) as response:
    responsive=json.load(response)
admin('/products/'+str(pid),'PATCH',{'imageIds':[media['id'],responsive['id']]})
legacy, sources=call('/products/'+str(pid))['imageSources']
assert legacy is None
for fmt in ['avif','webp']:
    candidates=sources[fmt].split(', ')
    assert [v.split()[-1] for v in candidates]==['192w','384w','768w']
    for item in candidates:
        with urllib.request.urlopen(item.split()[0]) as response:
            assert response.headers['Content-Type']=='image/'+fmt
            assert len(response.read())>10
admin('/products/'+str(pid),'PATCH',{'imageIds':[media['id']]})
from category_media import verify_category_media
verify_category_media(admin, call, compose, category, responsive, pid)
print('Verified legacy URL, AVIF and WebP upload variants and MIME types.')
delivery=admin('/delivery','POST',{'name':'Courier '+tag,'fee':3500,'currency':'UZS','serviceArea':'*','enabled':True},201)
guest=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
cart_path = '/cart/items/'+str(pid)
call(cart_path, 'PUT', dict(quantity=2, expectedQuantity=0), client=guest)
call(cart_path, 'PUT', dict(quantity=1, expectedQuantity=0), expected=409, client=guest)
assert call('/cart', client=guest)['items'][0]['quantity'] == 2
buyer=customer(tag,guest)
other=customer(tag+'b')
call('/admin/monitoring',token=buyer,expected=403)
call('/admin/monitoring/control','POST',{},buyer,403)
call('/telemetry','POST',dict(kind='error',client='app@def5678',password='redaction-test'),expected=422)
call('/telemetry','POST',dict(kind='vue',client='app@def5678'),expected=204)
control=urllib.request.Request(root+'/admin/monitoring/control?token=redaction-test',data=b'{}',
    headers={'Authorization':'Bearer '+owner,'X-Shop-Release':'admin@def5678','Content-Type':'application/json'})
try:
    urllib.request.urlopen(control)
    raise AssertionError('Expected staging control failure')
except urllib.error.HTTPError as error:
    assert error.code==500
    trace=error.headers['X-Request-ID']
events=admin('/monitoring')['items']
assert 'redaction-test' not in json.dumps(events) and owner not in json.dumps(events)
assert any(e['id']==trace and e['release']=='abc1234' and e['client']=='admin@def5678' and e['status']==500 for e in events)
assert any(e['client']=='app@def5678' and e['kind']=='vue' for e in events)
assert call('/metrics',extra=metrics_header)['events']['server']>=1
print('Verified staging control error, release, trace ID, access and redaction.')
call('/admin/settings',token=buyer,expected=403)
assert call('/cart',token=buyer)['items'][0]['quantity']==2
from cart_sync import verify_cart_sync
verify_cart_sync(call, other, pid)
call('/products/'+str(pid)+'/reviews','POST',{'rating':5,'comment':'Fresh'},buyer,201)
assert not call('/products/'+str(pid))['reviews']
review=admin('/reviews?q=Apples')['items'][-1]
admin('/reviews/%s/moderation'%review['id'],'POST',{'decision':'approve'})
assert call('/products/'+str(pid))['rating']==5
def quote(token):
    return call('/checkout/quote','POST',{'address':'Market Street','delivery':delivery['id'],'payment':'cash'},token)
def place(token,q,key,expected=200):
    return call('/orders','POST',{'quoteId':q['id']},token,expected,{'Idempotency-Key':key})
from zones import verify_zones
south = verify_zones(call, admin, buyer, delivery["id"], place)
old=quote(buyer)
assert old['total']==46500
admin('/delivery/'+str(delivery['id']),'PATCH',{'fee':4500})
for _ in range(2):
    revision = place(buyer, old, tag, 409)
    assert revision['code'] == 'PRICE_CHANGED' and revision['quote']['total'] == 47500
    assert revision['quote']['deliveryFee'] == 4500 and revision['quote']['id'] != old['id']
    assert call('/orders', token=buyer)['total'] == 0
    assert call('/products/'+str(pid))['stock'] == 3
assert admin("/alerts","PATCH",dict(topics=["placed"]))["configured"]
valid=call('/checkout/quote','POST',dict(address='Market Street',deliveryZoneId=south,
            delivery=delivery['id'],payment='cash'),buyer)
assert valid['total']==47500
with concurrent.futures.ThreadPoolExecutor(2) as pool:
    receipts=list(pool.map(lambda _:place(buyer,valid,tag),range(2)))
order=receipts[0]
assert admin("/alerts")["pending"]==1
subprocess.run(compose+["exec","-T","php","php","-d","zend.assertions=1","tests/alerts.php"],check=True)
admin("/alerts","PATCH",dict(topics=[]))
verify_checkout_history(compose, place, buyer, other, valid, tag, order)
assert place(buyer, valid, tag)['id'] == order['id']
place(buyer, old, tag, 409)
assert call('/orders', token=buyer)['total'] == 1
assert order['deliveryZoneId'] == south and order['address'] == 'Market Street, South'
admin('/delivery-zones/'+str(south), 'PATCH', dict(isActive=False,name='Changed'))
assert call('/orders/'+str(order['id']),token=buyer)['address'] == 'Market Street, South'
assert order['id']==receipts[1]['id'] and order['paymentStatus']=='pending'
assert call('/products/'+str(pid))['stock']==1
verify_reorder(call, admin, order['id'], buyer, other, lambda client: login('customer-'+tag+'@example.test',client), pid, category['id'])
call('/orders/'+str(order['id']),token=other,expected=404)
call('/orders',expected=401)
assert call('/orders',token=other)=={'items':[], 'total':0, 'page':1, 'limit':10}
call('/orders?limit=101',token=buyer,expected=422)
from measure import verify_pagination
profile = verify_pagination(call, buyer, admin, compose, category['id'])
summary=call('/orders?page=1&limit=1',token=buyer)['items'][0]
assert summary['number']==order['reference']==order['number']
assert summary['trackingUrl']==order['trackingUrl']=='http://127.0.0.1:18511/orders/'+str(order['id'])
assert summary['itemsCount']==2 and summary['total']==47500 and summary['currency']=='UZS'
assert summary['status']=='placed' and summary['createdAt'].endswith('+00:00')
check_notifications(order, ['placed'])
oid='/orders/'+str(order['id'])+'/transitions'
for action in ['pack','ship','deliver']:
    fields=dict(version=order['version'],transition=action)
    if action=='ship':
        for url in ['javascript:alert(1)','//example.test','https://','ftp://example.test','https://user@host.test/']:
            admin(oid,'POST',dict(fields,trackingUrl=url),422)
        fields.update(carrier='Courier',trackingNumber='UZ-123',trackingUrl='https://carrier.example/UZ-123')
    order=admin(oid,'POST',fields)
    if action=='ship':
        detail=call('/orders/'+str(order['id']),token=buyer)
        assert detail['trackingNumber']=='UZ-123' and detail['shippedAt']
        sent=next(m for m in mailbox('messages')['messages'] if m['Subject'].endswith('shipped'))
        body=mailbox('message/'+sent['ID'])['Text']
        assert all(v in body for v in ['Courier','UZ-123',fields['trackingUrl'],detail['orderUrl']])
        call('/orders/'+str(order['id'])+'/returns','POST',dict(items=[]),buyer,409,
             {'Idempotency-Key':secrets.token_hex(16)})
        order=admin(oid,'POST',dict(version=order['version'],transition='tracking',trackingNumber='UZ-124',trackingUrl='http://carrier.example/UZ-124'))
        assert order['shippedAt']==detail['shippedAt'] and order['trackingNumber']=='UZ-124'
        print('Verified shipment URL validation, email, tracking API and updates.')
    if action == 'deliver':
        admin(oid, 'POST', fields, 409)
        admin(oid, 'POST', dict(fields, version=order['version']), 409)
        check_notifications(order, ['placed', 'shipped', 'delivered'])
        print('Verified COD total, instructions and one delivery email after both retries.')
    else:
        check_notifications(order, ['placed'] if action=='pack' else ['placed','shipped'])
assert order['paymentStatus']=='paid'
metrics=admin('/analytics')
assert metrics['revenue']==47500 and metrics['orders']==1 and metrics['units']==2
home_sections = call('/homepage')['sections']
assert home_sections['popular'][0]['id']==pid and home_sections['rated'][0]['id']==pid
if os.environ.get('SHOP_TEST_CLIENTS') == '1':
    cart_product = admin('/products', 'POST', dict(name='Cart sync '+tag, categoryId=category['id'],
                         description='Guest cart', currency='UZS', price=12000, stock=10, unit='kg', published=True), 201)
    fixture = create_stock_fixture(admin, category['id'])
    subprocess.run(['node', 'tests/clients.cjs'], check=True, env=dict(os.environ,
                   TEST_CART_PRODUCT=str(cart_product['id']),
                   TEST_VARIANT=str(fixture['id']), TEST_PRODUCT=str(pid), TEST_NAME=product['name'], TEST_OWNER=admin_email,
                   TEST_PASSWORD=password, TEST_ORDER=order['reference'],
                   TEST_ORDER_ID=str(order['id']), TEST_BUYER=buyer))
    submitted, = call(f"/orders/{order['id']}", token=buyer)['returns']
    assert submitted['status'] == 'requested'
    check_notifications(order, ['placed', 'shipped', 'delivered', 'return requested',
                                'refund recorded (pending, 100 UZS minor units)'])
    recorded, = admin(f"/orders/{order['id']}")['refunds']
    assert recorded['amount'] == 100 and recorded['status'] == 'pending'
    assert admin(f"/audit-logs?action=refund.created&entityType=refund&entityId={recorded['id']}")['total'] == 1
    admin(f"/refunds/{recorded['id']}", 'PATCH', dict(status='failed'))
    admin(f"/returns/{submitted['id']}/transitions", 'POST', dict(transition='reject'))
    assert admin(f"/products/{fixture['productId']}/variants")[0]['stockQuantity'] == 6
    assert admin(f"/inventory/movements?variantId={fixture['id']}&reason=manual_restock")['total'] == 1
# Two independently valid quotes compete for the final unit.
for session in (buyer, other):
    call('/cart/items/'+str(pid), 'PUT', {'quantity':1}, session)
attempts = [(session, quote(session), secrets.token_hex(8)) for session in (buyer, other)]
def compete(attempt):
    session, candidate, key = attempt
    try:
        return place(session, candidate, key)
    except AssertionError as error:
        assert error.args[0][2] == 409
        return None
with concurrent.futures.ThreadPoolExecutor(2) as pool:
    winners = [result for result in pool.map(compete, attempts) if result]
assert len(winners)==1 and call('/products/'+str(pid))['stock']==0
winner=winners[0]
action={'version':winner['version'], 'transition':'cancel'}
path='/orders/'+str(winner['id'])+'/transitions'
admin(path,'POST',action)
admin(path,'POST',action,409)
assert call('/products/'+str(pid))['stock']==1 and admin('/analytics')['revenue']==47500
# A second order belonging to the buyer makes pagination deterministic.
call('/cart/items/'+str(pid),'PUT',{'quantity':1},buyer)
second=place(buyer,quote(buyer),secrets.token_hex(10))
admin('/orders/'+str(second['id'])+'/transitions','POST',{'transition':'cancel','version':second['version']})
assert call('/me', token=buyer) == profile
assert 'orders' not in call('/me', 'PATCH', dict(name='Profile test'), buyer)
history=call('/orders',token=buyer)
assert history['items'][0]['id']==second['id'] and history['items'][-1]['id']==order['id']
assert history['total']==len(history['items'])
for page,item in enumerate(history['items'],1):
    result=call(f'/orders?limit=1&page={page}',token=buyer)
    assert result=={'page':page,'limit':1,'total':history['total'],'items':[item]}
assert call('/orders?limit=1&page=5',token=buyer)['items']==[]
assert not {o['id'] for o in call('/orders',token=other)['items']}.intersection(o['id'] for o in history['items'])
print('Verified order history, customer isolation, placement and shipment emails.')
verify_payme(call, admin, buyer, pid, delivery, place, check_notifications, owner)
verify_returns(call, admin, owner, buyer, other, order, pid, mailbox)
from inventory import verify_inventory, verify_catalog_offers
verify_inventory(call, admin, buyer, pid, quote, place)
from promos import verify_promos
verify_promos(call, admin, owner, buyer, other, pid, delivery)
from staff import verify_staff
verify_staff(call,admin,owner,customer,login,tag,pid,order['id'],password,compose)
from checkout_pricing import verify_checkout_pricing
verify_checkout_pricing(call, admin, buyer, pid, delivery['id'])
verify_stock_retry(admin, category['id'])
admin('/products/'+str(pid),'PATCH',{'published':False})
call('/products/'+str(pid),expected=404)
assert call('/orders/'+str(order['id']),token=buyer)['items'][0]['price']==21500
missing = call(f"/orders/{order['id']}/reorder", token=buyer)['items'][0]
assert missing['quantity'] == 0 and missing['price'] is None
call('/auth/logout','POST',token=buyer,expected=204)
call('/me',token=buyer,expected=401)
print('Verified permissions, guest merge, moderation, UZS quotes, concurrent retries, stock, snapshots, COD collection, analytics and logout.')

email='customer-'+tag+'b@example.test'
call('/auth/recover','POST',{'email':email},expected=202)
messages = mailbox('messages')['messages']
entry = next(m for m in messages if m['To'][0]['Address']==email)
token = re.search(r'http://127\.0\.0\.1:18511/reset#token=([a-f0-9]{64})', mailbox('message/'+entry['ID'])['Text']).group(1)
reset = {'token':token, 'password':secrets.token_urlsafe(20)}
call('/auth/reset','POST',reset,expected=204)
call('/auth/reset','POST',reset,expected=422)
call('/me',token=other,expected=401)
assert call('/auth/login','POST',{'email':email,'password':reset['password']})['token']
report = admin('/analytics')
assert report['grossRevenue'] == 97350 and report['refundedAmount'] == 73500
assert report['netRevenue'] == 23850  # Discounted COD sale after the other orders were refunded.
admin('/settings','PATCH',{'currency':'EUR'})
assert call('/settings')['currency']=='EUR'
assert admin('/analytics')['series'] == []
assert [m['id'] for m in admin('/settings')['availablePaymentMethods']] == ['cash']
admin('/settings','PATCH',{'paymentMethods':['cash','payme']},422)
assert call('/products')['items']==[]
euro = admin('/promo-codes','POST',dict(code='EURO17', discountType='fixed_amount',discountValue=100),201)
assert euro['currency']=='EUR'
assert admin('/orders/'+str(order['id']))['currency']=='UZS'
admin('/settings','PATCH',{'currency':'UZS'})
print('Verified competing checkouts, cancellation, SMTP recovery and single-use reset.')

from analytics import verify_analytics
verify_analytics(call, admin, customer('report'+tag), category['id'], delivery['id'], compose)
verify_catalog_offers(call, admin, category['id'])
promo_buyer = customer('zone'+tag)
probe = call('/products?q=OfferProbe&sort=price')['items'][0]
call('/cart/items/'+str(probe['id']), 'PUT', dict(quantity=1), promo_buyer)
assert call('/checkout/quote','POST',dict(address='Road', promoCode='EURO17'),promo_buyer,422)['code']=='promo_inactive'

request = urllib.request.Request(root + '/products', headers={'Origin': 'http://127.0.0.1:5185'})
with urllib.request.urlopen(request, timeout=20) as response:
    exposed = response.headers.get('Access-Control-Expose-Headers', '')
    assert 'retry-after' in [name.strip().lower() for name in exposed.split(',')], exposed
print('Verified Retry-After visibility for the storefront origin.')
verify_catalog_queries(call, compose)
from transfer import verify_transfer
verify_transfer(call,admin,promo_buyer)

if contracts is not None:
    document = subprocess.check_output(compose + ['exec', '-T', '-u', 'www-data', 'php',
        'bin/console', 'api:openapi:export', '--no-ansi'], text=True)
    subprocess.run(['node', 'tools/openapi/validate.mjs'], check=True, text=True,
                   input=json.dumps([json.loads(document), contracts]))
