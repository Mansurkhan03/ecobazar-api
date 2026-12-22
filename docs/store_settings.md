# StoreSettings

Singleton public contact information and enabled payment methods. Contains no credentials.

Persisted fields: id, currency, storeName, contactEmail, contactPhone, storeAddress, paymentMethods. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


Currency is an optional ISO 4217 override. Empty uses SHOP_CURRENCY, default UZS.

GET /api/settings returns storeName, contactEmail, contactPhone, storeAddress and effective currency. The customer checkout quote supplies eligible payment methods.

Payme is available for UZS when configured. Use the settings selector to activate it alongside cash. Credentials never belong in StoreSettings.
