SELECT 'zones', COUNT(*) FROM shop_delivery_zone;
SELECT d.id, COALESCE(z.code,'*'), COALESCE(z.name,'*')
FROM shop_delivery d LEFT JOIN shop_delivery_zone z ON z.id=d.delivery_zone_id ORDER BY d.id;
SELECT 'global routes', COUNT(*) FROM shop_delivery WHERE service_area='*' AND delivery_zone_id IS NULL;
SELECT 'legacy addresses', COUNT(*) FROM shop_address WHERE delivery_zone_id IS NULL;
SELECT 'legacy quotes', COUNT(*) FROM shop_quote WHERE delivery_zone_id IS NULL;
SELECT 'legacy purchases', COUNT(*) FROM shop_purchase WHERE delivery_zone_id IS NULL;
SELECT 'USD promos', COUNT(*) FROM shop_promo_code WHERE currency='USD';
SELECT 'blank store address', COUNT(*) FROM shop_store_settings WHERE store_address='';
