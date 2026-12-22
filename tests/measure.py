"""Lightweight regression measurements on the isolated commerce database."""
import json
import subprocess
import time
from statistics import median


def verify_pagination(call, token, admin, compose, category):
    ids = []
    for i in range(10):
        draft = dict(name=f'PageProbe {i}', categoryId=category, description='Pagination',
                     currency='UZS', price=100, stock=100, unit='kg', published=False)
        ids.append(admin('/products', 'POST', draft, 201)['id'])
    times = []
    for _ in range(5):
        start = time.perf_counter()
        profile = call('/me', token=token)
        times.append((time.perf_counter() - start) * 1000)
    size = len(json.dumps(profile, separators=(',', ':')).encode())
    print(f'Profile: {size} bytes JSON, median {median(times):.2f} ms')

    def selects():
        command = ['exec', '-T', 'db', 'sh', '-ec',
                   'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" -N "$MARIADB_DATABASE"']
        output = subprocess.check_output(compose + command, text=True,
                                         input="SHOW GLOBAL STATUS LIKE 'Com_select';")
        return int(output.split()[-1])

    before = selects()
    page = admin('/products?limit=1')
    print('Admin products:', page['total'], 'rows, limit 1, SELECT delta:', selects() - before)
    assert 'orders' not in profile and profile['addresses']
    assert len(page['items']) == 1 and page['items'][0]['images']
    query = '/products?q=pagePROBE&status=unpublished&limit=3&page='
    for number in range(5):
        result = admin(query + str(number + 1))
        assert result['total'] == len(ids)
        assert [p['id'] for p in result['items']] == ids[number * 3:(number + 1) * 3]
        assert all(p['variants'][0]['productId'] == p['id'] for p in result['items'])
    assert admin('/products?q=PageProbe&status=published')['total'] == 0
    assert admin('/products?q=PageProbe%25')['total'] == 0
    assert admin('/products?status=unknown')['items'] == []
    return profile
