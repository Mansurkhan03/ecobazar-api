import subprocess
from urllib.parse import urlparse


def verify_category_media(admin, call, compose, category, image, pid):
    cid = category['id']
    path = f'/categories/{cid}'

    def card():
        return next(c for c in call('/categories?view=cards') if c['id'] == cid)

    def prune():
        subprocess.run(
            compose + ['exec', '-T', '-u', 'www-data', 'php', 'bin/console', 'shop:prune'],
            check=True,
        )

    original = card()
    assert original['image'] is None
    admin(path, 'PATCH', {'imageId': 999999999}, 422)
    admin(path, 'PATCH', {'slug': 'invalid slug'}, 422)
    admin(path, 'PATCH', dict(imageId=image['id'], slug='test-produce', sortOrder=9, isFeatured=False))
    admin(path, 'PATCH', {'name': 'Renamed category'})
    current = card()
    assert current['slug'] == 'test-produce' and not current['isFeatured'] and current['sortOrder'] == 9
    assert current['image']['sources']['webp'] and current['image']['id'] == image['id']
    item = call(f'/products?categoryId={cid}')['items'][0]
    assert item['id'] == pid and item['categoryId'] == cid
    call('/products?categoryId=-1', expected=422)

    # Age the upload past the grace period before testing each reference independently.
    subprocess.run(
        compose + ['exec', '-T', 'db', 'sh', '-ec',
                   'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" "$MARIADB_DATABASE"'],
        input=f"UPDATE shop_media SET created=1 WHERE id={image['id']};",
        text=True, check=True,
    )
    prune()
    assert card()['image']['id'] == image['id']
    post = admin('/homepage', 'POST', dict(kind='news', title='Test', imageId=image['id']), 201)
    admin(path, 'PATCH', dict(imageId=None, name=category['name'], isFeatured=True,
                              sortOrder=0, slug=original['slug']))
    prune()
    assert card()['image'] is None
    saved = next(i for i in admin('/homepage')['items'] if i['id'] == post['id'])
    assert saved['media']['id'] == image['id']
    entry = '/homepage/' + str(post['id'])
    legacy = admin(entry, 'PUT', dict(kind='news', title='Test', image=urlparse(saved['image']).path))
    assert legacy['media']['id'] == image['id']
    admin(entry, 'PUT', dict(kind='news', title='Mobile only', mobileImageId=image['id']))
    prune()
    assert admin('/media')['items'][0]['id'] == image['id']
    admin('/media/'+str(image['id']), 'PATCH', dict(inLibrary=True))
    admin(entry, 'DELETE', expected=204)
    prune()
    assert admin('/media')['items'][0]['inLibrary']
    admin(path, 'PATCH', dict(visible=False))
    assert all(c['id'] != cid for c in call('/categories?view=cards'))
    admin(path, 'PATCH', dict(visible=True))
    print('Verified stable categories, responsive images and shared media retention.')
