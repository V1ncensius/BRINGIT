-- Normalize a corrupted delimiter in seeded package feature lists.
UPDATE subscription_plans SET features=REPLACE(features,'??',' | ') WHERE features LIKE '%??%';
