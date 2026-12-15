"""Integration checks against an already-running local Drupal installation.

Creates isolated anonymous carts and removes their items after the checks.
Usage: python scripts/smoke_test.py
"""
import json
import http.cookiejar
import urllib.request
import urllib.error
import unittest

BASE = 'http://localhost:8000'

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(self.jar))
        self.token = None

    def request(self, path, payload=None, token=True):
        headers = {'Accept': 'application/json'}
        if payload is not None:
            if token and self.token is None:
                self.token = self.request('/api/komorebi/sesion')[1]['token']
            headers['Content-Type'] = 'application/json'
            if token:
                headers['X-CSRF-Token'] = self.token
        request = urllib.request.Request(BASE + path, headers=headers,
            data=json.dumps(payload).encode() if payload is not None else None)
        try:
            with self.opener.open(request, timeout=30) as response:
                raw = response.read().decode('utf-8', errors='replace')
                return response.status, json.loads(raw) if 'application/json' in response.headers.get('Content-Type', '') else raw
        except urllib.error.HTTPError as error:
            raw = error.read().decode('utf-8', errors='replace')
            error.close()
            try:
                raw = json.loads(raw)
            except json.JSONDecodeError:
                pass
            return error.code, raw

class StoreIntegrationTest(unittest.TestCase):
    def setUp(self):
        self.client = Client()

    def tearDown(self):
        status, cart = self.client.request('/api/komorebi/carrito')
        if status == 200:
            for item in cart['items']:
                self.client.request('/api/komorebi/carrito', {'item_id': item['id'], 'quantity': 0})

    def test_catalog_and_pages(self):
        status, data = self.client.request('/api/komorebi/catalogo')
        self.assertEqual(status, 200)
        self.assertGreaterEqual(data['count'], 12)
        self.assertTrue(all(b['price'] > 0 and b['currency'] == 'COP' for b in data['products']))
        for path, expected in [('/', 'Tu próxima gran'), ('/catalogo', 'Un mundo entre páginas'), ('/libro/1', 'Haruki Murakami'), ('/user/login', 'user-login-form'), ('/user/register', 'user-register-form')]:
            with self.subTest(path=path):
                status, body = self.client.request(path)
                self.assertEqual(status, 200)
                self.assertIn(expected, body)
        self.assertEqual(self.client.request('/themes/custom/komorebi/css/store.css')[0], 200)
        self.assertEqual(self.client.request('/themes/custom/komorebi/images/tokio.svg')[0], 200)

    def test_cart_price_quantity_and_isolation(self):
        status, cart = self.client.request('/api/komorebi/carrito', {'variation_id': 1, 'quantity': 2})
        self.assertEqual(status, 200)
        self.assertEqual(cart['count'], 2)
        self.assertEqual(cart['total'], 138000)
        item = cart['items'][0]['id']
        other = Client()
        self.assertEqual(other.request('/api/komorebi/carrito')[1]['count'], 0)
        self.assertEqual(other.request('/api/komorebi/carrito', {'item_id': item, 'quantity': 0})[0], 404)
        status, cart = self.client.request('/api/komorebi/carrito', {'item_id': item, 'quantity': 1})
        self.assertEqual(cart['total'], 69000)
        self.assertEqual(self.client.request('/api/komorebi/carrito', {'variation_id': 1, 'quantity': 20})[0], 422)
        self.assertEqual(self.client.request('/api/komorebi/carrito', {'variation_id': 999999})[0], 404)
        # A fresh client must be unable to access this visitor's checkout.
        self.assertIn(other.request('/checkout/' + str(cart['order_id']))[0], [403, 404])
        self.assertEqual(self.client.request('/api/komorebi/carrito')[1]['count'], 1)

    def test_csrf_and_admin_protection(self):
        self.assertEqual(self.client.request('/api/komorebi/carrito', {'variation_id': 1}, token=False)[0], 403)
        self.assertEqual(self.client.request('/api/komorebi/chat', {'message': 'Hola'}, token=False)[0], 403)
        self.assertEqual(self.client.request('/admin/config/services/komorebi')[0], 403)
        self.assertNotEqual(self.client.request('/private/komorebi.sqlite')[0], 200)

    def test_mercadopago_waits_for_credentials(self):
        self.assertEqual(self.client.request('/payment/notify/mercadopago', {'type': 'payment', 'data': {'id': '123'}}, token=False)[0], 503)
        self.assertEqual(self.client.request('/payment/notify/mercadopago')[0], 405)
        self.assertEqual(self.client.request('/private/mercadopago.local.php')[0], 403)

    def test_chat_search_uses_catalog(self):
        status, data = self.client.request('/api/komorebi/chat', {'message': 'Murakami'})
        self.assertEqual(status, 200)
        self.assertEqual(data['mode'], 'local')
        self.assertEqual(data['products'][0]['title'], 'Tokio blues')
        self.assertEqual(self.client.request('/api/komorebi/chat', {'message': ''})[0], 400)

if __name__ == '__main__':
    unittest.main(verbosity=2)
