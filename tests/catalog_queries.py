"""Check public catalog query growth against an isolated MariaDB database."""
from statistics import median
import subprocess


def verify_catalog_queries(call, compose):
    def sql(statement):
        command = compose + ['exec', '-T', 'db', 'sh', '-ec',
            'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -BN -u "$MARIADB_USER" "$MARIADB_DATABASE"']
        return subprocess.check_output(command, text=True, input=statement).strip()

    # Distinct categories and media prevent Doctrine's identity map from hiding N+1.
    sql("""
        INSERT INTO shop_category(id,name,visible)
            SELECT 90000+seq, CONCAT('Group',seq), 1 FROM seq_1_to_12;
        INSERT INTO shop_media(id,filename,created)
            SELECT 90000+seq, CONCAT('picture',seq,'.webp'), 1 FROM seq_1_to_13;
        INSERT INTO shop_product(id,name,category_id,description,price,currency,stock,unit,published,image_ids)
            SELECT 90000+seq, CONCAT('BatchProbe ',seq), 90000+seq, 'Probe', 200-seq, 'UZS', 1, 'kg', 1,
                   JSON_ARRAY(90013,90000+seq) FROM seq_1_to_12;
        INSERT INTO shop_product_variant
            (product_id,sku,label,unit,price,stock_quantity,is_default,is_active,sort_order)
            SELECT 90000+seq, CONCAT('BATCH-',seq), 'Pack', 'kg', 200-seq, 1, 1, 1, 0 FROM seq_1_to_12;
        INSERT INTO shop_review(owner,product_id,author,rating,comment,status)
            SELECT 1,90000+seq,'Buyer',4,CONCAT('Rating ',seq),'approved' FROM seq_1_to_12;
        INSERT INTO shop_review(owner,product_id,author,rating,comment,status) VALUES
            (2,90001,'Second',5,'Great','approved'),(3,90001,'Hidden',1,'Pending','pending');
    """)

    def selects():
        return int(sql("SHOW GLOBAL STATUS LIKE 'Com_select'").split()[-1])

    path = '/products?q=BatchProbe&sort=price'
    counts = []
    for size, suffix in [(1, '&category=Group1'), (12, '')]:
        samples = []
        for _ in range(3):
            before = selects()
            page = call(path + suffix)
            samples.append(selects() - before)
        counts.append(median(samples))
        print(f'Public catalog {size} products: SELECT deltas {samples}')
        assert page['total'] == len(page['items']) == size
        for i, row in enumerate(page['items']):
            n = size - i
            assert row['id'] == 90000 + n and row['category'] == f'Group{n}'
            assert row['price'] == 200 - n and row['sku'] == f'BATCH-{n}'
            assert [url.split('/')[-1] for url in row['images']] == ['picture13.webp', f'picture{n}.webp']
            assert row['rating'] == (4.5 if n == 1 else 4)
            assert [r['comment'] for r in row['reviews']] == ([f'Rating {n}', 'Great'] if n == 1 else [f'Rating {n}'])
        assert page['items'][-1] == call('/products/90001')
    assert call(path + '&page=2') == {'items': [], 'total': 12}
    filtered = call(path + '&minRating=4&facets=1')
    assert filtered['total'] == 12 and filtered['categoryCounts']['Group1'] == 1
    assert filtered['priceCeiling'] >= 199
    assert call(path + '&minRating=5')['total'] == 0
    # The database health check can add two SELECTs during a sample.
    assert counts[1] <= counts[0] + 2 and counts[1] <= 9, counts
