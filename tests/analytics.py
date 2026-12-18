from datetime import datetime, timezone
from secrets import token_hex
from subprocess import run


def verify_analytics(call, admin, buyer, category, delivery, compose):
    assert compose[-1].startswith('ecobazar-test-')
    call('/admin/analytics', token=buyer, expected=403)
    admin('/analytics?from=2020-01-02&to=2020-01-01', expected=422)
    product = admin('/products', 'POST', dict(name='Report fixture', categoryId=category,
                    description='Two settlement dates', price=9_995_500, currency='UZS',
                    stock=2, unit='kg', published=True), 201)

    def purchase():
        call(f"/cart/items/{product['id']}", 'PUT', dict(quantity=1), buyer)
        quote = call('/checkout/quote', 'POST', dict(address='Market Street', delivery=delivery,
                     payment='cash'), buyer)
        assert quote['total'] == 10_000_000
        order = call('/orders', 'POST', dict(quoteId=quote['id'], expectedTotal=quote['total']),
                     buyer, extra={'Idempotency-Key': token_hex(12)})
        for step in ['pack', 'ship', 'deliver']:
            order = admin(f"/orders/{order['id']}/transitions", 'POST',
                          dict(transition=step, version=order['version']))
        return order['id']

    def refund(order, amount, status='completed'):
        path = f'/orders/{order}/refunds'
        body = dict(amount=amount, provider='cod', status=status, reason='Settlement')
        headers = {'Idempotency-Key': token_hex(12)}
        record = admin(path, 'POST', body, 201, headers)
        assert admin(path, 'POST', body, 200, headers) == record
        return record['id']

    first, second = purchase(), purchase()
    refund(first, 3_000_000)
    refund(first, 1_000_000, 'pending')
    failed = refund(first, 500_000, 'pending')
    admin(f'/refunds/{failed}', 'PATCH', dict(status='failed'))
    refund(second, 2_000_000)
    refund(second, 1_500_000)
    later = refund(second, 100_001, 'pending')
    admin(f'/refunds/{later}', 'PATCH', dict(status='completed'))

    # Pin only these fixtures to UTC boundaries in the disposable database.
    day = int(datetime(2020, 1, 1, tzinfo=timezone.utc).timestamp())
    sql = f"""
        UPDATE shop_purchase SET placed={day}, collected={day} WHERE id={first};
        UPDATE shop_purchase SET placed={day+86400}, collected={day+86400} WHERE id={second};
        UPDATE shop_refund SET created_at={day}, completed_at=IF(status='completed',{day+86399},NULL)
          WHERE purchase_id={first};
        UPDATE shop_refund SET created_at={day+86400}, completed_at=IF(id={later},{day+172800},{day+86400})
          WHERE purchase_id={second};
    """
    run(compose + ['exec', '-T', 'db', 'sh', '-ec',
                   'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE"'],
        input=sql, text=True, check=True)

    def check(start, end, gross, refunds, orders):
        report = admin(f'/analytics?from=2020-01-0{start}&to=2020-01-0{end}')
        assert report['currency'] == 'UZS' and report['timezone'] == 'UTC'
        assert report['orders'] == report['units'] == orders
        assert report['grossRevenue'] == gross and report['refundedAmount'] == refunds, report
        assert report['netRevenue'] == report['revenue'] == gross - refunds
        for key in ['grossRevenue', 'refundedAmount', 'netRevenue', 'orders']:
            assert sum(row[key] for row in report['series']) == report[key]
        return report['series']

    one, = check(1, 1, 10_000_000, 3_000_000, 1)
    two, = check(2, 2, 10_000_000, 3_500_000, 1)
    three, = check(3, 3, 0, 100_001, 0)
    assert check(1, 3, 20_000_000, 6_600_001, 2) == [one, two, three]
    assert [row['date'] for row in [one, two, three]] == ['2020-01-01', '2020-01-02', '2020-01-03']
    assert check(4, 4, 0, 0, 0) == []
    print('Verified gross, completed refunds, partial replays, signed net, UTC boundaries and daily totals.')
