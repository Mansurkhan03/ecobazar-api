SELECT COUNT(*), SUM(total) FROM shop_purchase;
SELECT id,owner,reference,address,delivery_method,delivery_fee,currency,total,items_json,
       subtotal_before_discount,discount_amount,quote_id,status,payment_status FROM shop_purchase ORDER BY id;
SELECT id,owner,address FROM shop_address ORDER BY id;
SELECT id,owner,address,delivery,fingerprint FROM shop_quote ORDER BY id;
SELECT id,name,fee,currency,service_area,enabled FROM shop_delivery ORDER BY id;
SELECT id,code,discount_type,discount_value,is_active FROM shop_promo_code ORDER BY id;
SELECT id,currency,store_name FROM shop_store_settings ORDER BY id;
SELECT id,filename,created FROM shop_media ORDER BY id;
