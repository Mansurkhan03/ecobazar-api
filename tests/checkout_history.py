"""Measure real checkout retries in the isolated MariaDB commerce stack."""
import subprocess
from statistics import median
from time import perf_counter


def verify_checkout_history(compose, place, buyer, other, quote, key, order):
    def sql(statement):
        command = compose + ['exec', '-T', 'db', 'sh', '-ec',
            'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -BN -u "$MARIADB_USER" "$MARIADB_DATABASE"']
        return subprocess.check_output(command, text=True, input=statement).strip()

    def sent():
        # This counter covers the entire disposable DB, including health checks.
        return int(sql("SHOW GLOBAL STATUS LIKE 'Bytes_sent'").split()[-1])

    owner = int(sql(f"SELECT owner FROM shop_purchase WHERE id={order['id']}"))
    previous = 1
    for size in (10, 1000, 10000):
        sql(f"""INSERT INTO shop_purchase
            (owner,reference,customer_name,customer_email,address,delivery_method,delivery_fee,
             currency,total,items_json,status,payment_status,payment,version,placed,collected,quote_id,request_key)
            SELECT {owner},CONCAT('history-',seq),'Test','test@example.test','Test','Test',0,
                   'UZS',100,'[]','cancelled','unpaid','cash',1,1,0,1000000+seq,CONCAT('history-key-',seq)
            FROM seq_{previous}_to_{size-1}""")
        previous = size
        assert int(sql(f"SELECT COUNT(*) FROM shop_purchase WHERE owner={owner}")) == size
        before = sent()
        times = []
        for _ in range(5):
            start = perf_counter()
            receipt = place(buyer, quote, key)
            times.append((perf_counter() - start) * 1000)
            assert receipt['id'] == order['id']
        transferred = sent() - before
        print(f'Checkout history {size}: median {median(times):.2f} ms, DB bytes over 5 retries {transferred}')
        assert transferred < 256 * 1024, 'Checkout retry loaded the customer history'

    for predicate in ("request_key='history-key-9999'", "quote_id=1009999"):
        plan = sql(f"EXPLAIN SELECT * FROM shop_purchase WHERE owner={owner} AND {predicate} LIMIT 1")
        print('Checkout EXPLAIN:', plan)
        assert plan.split('\t')[3] == 'const', plan

    # Both keys already exist. The conflict must win even if the requested
    # quote belongs to an older order than the order holding the supplied key.
    place(buyer, quote, 'history-key-9999', 409)
    place(buyer, {'id': 1009999}, key, 409)
    before = sent()
    assert place(buyer, quote, key + '-new')['id'] == order['id']
    place(buyer, {'id': 2000000}, key + '-unused', 404)
    assert sent() - before < 256 * 1024, 'Checkout key miss loaded the customer history'
    place(other, quote, key, 404)
    sql(f"""DELETE FROM shop_purchase WHERE owner={owner} AND quote_id BETWEEN 1000001 AND 1009999
            AND request_key=CONCAT('history-key-',quote_id-1000000)""")
