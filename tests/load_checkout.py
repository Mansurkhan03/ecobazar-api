"""Run only through bin/load-test-checkout, inside its disposable copy."""
import sys
import json
import math
import os
import secrets
import subprocess
import threading
import time
import urllib.error
import urllib.request
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

project = os.environ['COMPOSE_PROJECT_NAME']
if sys.flags.optimize or not project.startswith('ecobazar-load-') or Path.cwd().name.lower() != project:
    raise SystemExit('Use bin/load-test-checkout')
compose = ['bin/compose', '-p', project]
address = subprocess.check_output(compose + ['port', 'nginx', '80'], text=True).strip()
if not address.startswith('127.0.0.1:'):
    raise SystemExit('Expected isolated loopback port')
root = 'http://' + address + '/api'
client = urllib.request.build_opener(urllib.request.ProxyHandler({}))


def sql(statement):
    out = subprocess.check_output(compose + ['exec', '-T', 'db', 'sh', '-ec',
        'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -N -B -u "$MARIADB_USER" "$MARIADB_DATABASE"'],
        input=statement, text=True)
    return [line.split('\t') for line in out.splitlines()]


def call(path, token='', data=None, method='POST', key=None):
    headers = {'Content-Type': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    if key:
        headers['Idempotency-Key'] = key
    req = urllib.request.Request(root + path, json.dumps(data).encode(), headers, method=method)
    try:
        response = client.open(req, timeout=60)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = json.loads(response.read())
        if key:
            return response.status, body, int(response.headers['X-Load-Ns']) / 1e6
        assert response.status in (200, 201), (path, response.status, body)
        return body


def waits():
    return {name: int(value) for name, value in sql(
        "SHOW GLOBAL STATUS WHERE Variable_name IN ('Innodb_row_lock_time','Innodb_row_lock_waits','Innodb_deadlocks')")}


def percentiles(samples):
    return [round(sorted(samples)[math.ceil(len(samples)*p/100)-1], 2) for p in (50, 95, 99)]


def run(name, products, expected, promo=False):
    attempts = []
    for token, product in zip(users, products):
        call(f'/cart/items/{product}', token, {'quantity': 1}, 'PUT')
        payload = dict(address='Market Street', payment='cash', delivery=delivery)
        if promo:
            payload['promoCode'] = 'LIMIT5'
        quote = call('/checkout/quote', token, payload)
        attempts.append((token, dict(quoteId=quote['id']), secrets.token_hex(12)))
    count = len(products)
    assert len(attempts) == count
    barrier = threading.Barrier(count, timeout=30)

    def submit(attempt):
        token, payload, key = attempt
        barrier.wait()
        start = time.perf_counter()
        status, body, lock = call('/orders', token, payload, key=key)
        return start, time.perf_counter(), status, body, lock

    before = waits()
    with ThreadPoolExecutor(count) as pool:
        results = list(pool.map(submit, attempts))
    delta = {k: v-before[k] for k, v in waits().items()}
    elapsed = max(r[1] for r in results)-min(r[0] for r in results)
    print(name, json.dumps(dict(rps=round(count/elapsed, 2),
        http_ms=percentiles([(r[1]-r[0])*1000 for r in results]),
        lock_ms=percentiles([r[4] for r in results]), status=Counter(r[2] for r in results),
        retries=0, unexpected=sum(r[2] not in (200, 422 if promo else 409) for r in results), **delta)), flush=True)
    assert delta['Innodb_deadlocks'] == 0
    wins = [r[3] for r in results if r[2] == 200]
    assert len(wins) == expected
    assert sorted(row["items"][0]["id"] for row in wins) == sorted(
        p for p, result in zip(products, results) if result[2] == 200)
    for _, _, status, body, _ in results:
        if status != 200:
            if promo:
                assert status == 422 and body['code'] == 'promo_exhausted', body
            else:
                assert status == 409 and 'availability' in body['detail'], body
    ids = ','.join(str(row['id']) for row in wins)
    movements = sql(f"""SELECT variant_id,stock_before,stock_after,quantity_delta,reference_id
        FROM shop_inventory_movement WHERE reason='sale' AND reference_id IN ({ids}) ORDER BY id""")
    assert sorted(int(m[4]) for m in movements) == sorted(o['id'] for o in wins)
    for variant, old, new, change, _ in movements:
        assert int(old) == balances[variant] and int(change) == -1
        balances[variant] -= 1
        assert int(new) == balances[variant] >= 0
    assert balances == {v:int(n) for v,n in sql('SELECT id,stock_quantity FROM shop_product_variant')}
    assert sql('SELECT COUNT(*) FROM shop_product p JOIN shop_product_variant v ON p.id=v.product_id WHERE v.is_default AND p.stock<>v.stock_quantity') == [['0']]
    if name == 'hot':
        assert sql(f'SELECT stock FROM shop_product WHERE id={hot}') == [['0']]
    if promo:
        assert sql('SELECT used_count FROM shop_promo_code') == [['5']]
        assert sql('SELECT COUNT(*) FROM shop_purchase WHERE promo_code IS NOT NULL') == [['5']]


password = secrets.token_urlsafe(24)
email = 'load@example.test'
subprocess.run(compose + ['exec','-T','-u','www-data','php','bin/console','shop:create-admin',email],
               input=password+'\n', text=True, check=True)
assert sql('SELECT COUNT(*) FROM shop_purchase') == [['0']]
# Reuse the generated password hash for separate synthetic customer identities.
sql("INSERT INTO user (email,password,roles,created_at) " +
    " UNION ALL ".join(f"SELECT 'u{i}@example.test',password,'[]',NOW() FROM user WHERE email='{email}'" for i in range(30)))


def login(mail):
    return call('/auth/login', data=dict(email=mail,password=password))['token']


admin = login(email)
users = [login(f'u{i}@example.test') for i in range(30)]
category = call('/admin/categories',admin,dict(name='Load',visible=True))['id']
delivery = call('/admin/delivery',admin,dict(name='Local',fee=3500,currency='UZS',serviceArea='*',enabled=True))['id']
call('/admin/promo-codes',admin,dict(code='LIMIT5',discountType='percentage',discountValue=10,usageLimit=5))
items = [call('/admin/products',admin,dict(name=f'Load {i}',categoryId=category,description='Fruit',
    currency='UZS',price=21500,stock=10 if i==20 else 100,unit='kg',published=True))['id'] for i in range(21)]
hot = items.pop()
balances = {v:int(n) for v,n in sql('SELECT id,stock_quantity FROM shop_product_variant')}
run('disjoint',items,20)
run('hot',[hot]*30,10)
# Winners have empty carts. Remove the hot line for every loser before the promo race.
for token in users[:20]:
    call(f'/cart/items/{hot}',token,{'quantity':0},'PUT')
run('promo',items,5,True)
assert sql('SELECT COUNT(*) FROM shop_purchase') == [['35']]
assert sql("SELECT COUNT(*) FROM shop_inventory_movement WHERE reason='sale'") == [['35']]
print('Verified 35 orders, 35 exact sales, zero oversell and five redemptions.')

# Reverse insertion order on alternating carts while staff add one unit per sale.
pair = items[:2]
variants = sql(f'SELECT id FROM shop_product_variant WHERE product_id IN ({pair[0]},{pair[1]}) ORDER BY id')
jobs = []
for index, token in enumerate(users[:10]):
    call(f'/cart/items/{items[index]}', token, {'quantity': 0}, 'PUT')
    for product in (pair if index % 2 else reversed(pair)):
        call(f'/cart/items/{product}', token, {'quantity': 1}, 'PUT')
    quote = call('/checkout/quote', token, dict(address='Market Street',payment='cash',delivery=delivery))
    jobs.append(('/orders', token, dict(quoteId=quote['id'])))
    for variant, in variants:
        jobs.append((f'/admin/variants/{variant}/adjust-stock', admin,
                     dict(quantityDelta=1, reason='manual_restock')))

barrier = threading.Barrier(30, timeout=30)


def mix(job):
    barrier.wait()
    return call(*job, key=secrets.token_hex(12))


last = sql('SELECT MAX(id) FROM shop_inventory_movement')[0][0]
before = waits()
with ThreadPoolExecutor(30) as pool:
    assert all(status == 200 for status, _, _ in pool.map(mix, jobs))
assert waits()['Innodb_deadlocks'] == before['Innodb_deadlocks']
for variant, in variants:
    lines = sql(f"""SELECT stock_before,stock_after,quantity_delta,reason FROM shop_inventory_movement
        WHERE variant_id={variant} AND id>{last} ORDER BY id""")
    assert Counter(row[3] for row in lines) == {'sale':10,'manual_restock':10}
    balance = balances[variant]
    for old, new, change, reason in lines:
        assert int(old) == balance and int(change) == (1 if reason == 'manual_restock' else -1)
        balance += int(change)
        assert int(new) == balance >= 0
    assert balance == balances[variant]
    assert sql(f"""SELECT v.stock_quantity,p.stock FROM shop_product_variant v
        JOIN shop_product p ON v.product_id=p.id WHERE v.id={variant}""") == [[str(balance)]*2]
print('Verified 10 reversed two-item checkouts plus 20 concurrent adjustments, 40 exact movements.')
