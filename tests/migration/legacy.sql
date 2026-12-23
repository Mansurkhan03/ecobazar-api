-- Synthetic data for the main schema at Version20261218000300.
INSERT INTO shop_store_settings(currency,store_name,contact_email,contact_phone,payment_methods)
VALUES ('USD','Fixture','store@example.test','000','["cod"]');
INSERT INTO shop_delivery(id,name,fee,currency,service_area,enabled) VALUES
(11,'Regular',100,'USD','North',1),(15,'Express',200,'USD','North',1),
(18,'General',300,'USD','*',1),(22,'Inactive',400,'USD','north',0);
INSERT INTO shop_address(owner,address) VALUES (1,'Bog‘ ko‘chasi, 1'),(2,'South, 2');
INSERT INTO shop_promo_code(code,discount_type,discount_value,is_active,created_at,updated_at)
VALUES ('SAVE','fixed',50,1,1700000000,1700000000),('OLD','percent',10,0,1700000000,1700000000);
INSERT INTO shop_quote(id,owner,address,delivery,payment,fingerprint,expires) VALUES
(1,1,'Bog‘ ko‘chasi, 1',11,'cod','first',1700000010),
(2,2,'South, 2',18,'cod','second',1700000010);
INSERT INTO shop_purchase(owner,reference,customer_name,customer_email,address,delivery_method,
 delivery_fee,currency,total,items_json,status,payment_status,payment,version,placed,collected,
 quote_id,request_key,subtotal_before_discount) VALUES
(1,'TEST-1','One','one@example.test','Bog‘ ko‘chasi, 1','Regular',100,'USD',1100,
 '[{"id":1,"quantity":1,"price":1000}]','delivered','paid','cod',1,1700000000,1700000010,1,'first',1000),
(2,'TEST-2','Two','two@example.test','South, 2','General',300,'USD',3000000300,
 '[{"id":2,"quantity":3,"price":1000000000}]','pending','unpaid','cod',1,1700000000,0,2,'second',3000000000);
INSERT INTO shop_media(filename,created) VALUES ('first.webp',1700000000),('second.webp',1700000001);
