from datetime import datetime
from urllib.parse import quote
from urllib.request import urlopen, Request
from urllib.error import HTTPError
from xml.etree import ElementTree


def verify_sitemap(root, admin, category, product):
    url = root + '/sitemap.xml'
    origin = 'http://127.0.0.1:18511'
    product_path = '/products/' + str(product['id'])
    category_path = '/categories/' + str(category['id'])
    variant_path = '/variants/' + str(product['variants'][0]['id'])
    home = origin + '/'
    catalog = origin + '/shop?category=' + quote(category['name'], safe='')
    detail = origin + '/product/' + str(product['id'])
    ns = '{http://www.sitemaps.org/schemas/sitemap/0.9}'

    def read():
        with urlopen(url) as response:
            assert response.headers.get_content_type() == 'application/xml'
            assert 'public' in response.headers['Cache-Control'] and 'max-age=300' in response.headers['Cache-Control']
            tree = ElementTree.fromstring(response.read())
            assert tree.tag == ns+'urlset'
            for item in tree:
                assert datetime.fromisoformat(item.findtext(ns+'lastmod').replace('Z','+00:00')).tzinfo
            return {item.findtext(ns+'loc') for item in tree}

    assert read() == {home, catalog, detail}
    with urlopen(url) as response:
        validator = response.headers['ETag']
    try:
        urlopen(Request(url, headers={'If-None-Match': validator}))
        raise AssertionError('Expected conditional cache hit')
    except HTTPError as error:
        assert error.code == 304
    for path, field in [(product_path,'published'), (variant_path,'isActive'), (category_path,'visible')]:
        admin(path, 'PATCH', {field: False})
        assert read() == ({home} if field == 'visible' else {home,catalog})
        admin(path, 'PATCH', {field: True})
    assert read() == {home, catalog, detail}
    print('Verified sitemap XML, timestamps, visibility, canonical links and HTTP caching.')
