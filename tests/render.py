"""Exercise the isolated Render container on first boot and restart."""
import json
import os
import sys
from urllib.parse import urlparse
from urllib.request import Request, urlopen

root = sys.argv[1]
assert urlparse(root).hostname == "127.0.0.1"


def call(path, data=None, headers=None, method=None):
    request = Request(root + path, json.dumps(data).encode() if data else None,
                      {"Content-Type": "application/json", **(headers or {})}, method=method)
    with urlopen(request, timeout=10) as response:
        return json.load(response), response.headers


login, _ = call("/auth/login", {"email": "owner@example.test", "password": os.environ["TEST_SECRET"]})
profile, _ = call("/me", headers={"Authorization": "Bearer " + login["token"]})
assert "ROLE_ADMIN" in profile["roles"]
products, _ = call("/products")
assert len(products["items"]) == 2
_, headers = call("/cart")
cookie = next(c for c in headers.get_all("Set-Cookie", []) if c.startswith("shop_cart="))
attributes = {part.strip().lower() for part in cookie.split(";")[1:]}
assert {"secure", "httponly", "samesite=none"} <= attributes
guest = {"Cookie": cookie.split(";")[0]}
for product in products["items"]:
    call("/cart/items/" + str(product["id"]), {"quantity": 2, "expectedQuantity": 0}, guest, "PUT")
cart, _ = call("/cart", headers=guest)
assert [item["quantity"] for item in cart["items"]] == [2, 2]
print("Verified Render admin JWT, sample products, secure cookie and guest cart.")
