-- ============================================
-- فایل بروزرسانی دیتابیس
-- اگر قبلاً database.sql را import کرده‌اید
-- این فایل را اجرا کنید
-- ============================================

-- اضافه کردن ستون description به جدول customers
ALTER TABLE customers ADD COLUMN IF NOT EXISTS description TEXT DEFAULT NULL AFTER address;

-- اضافه کردن ستون status به جدول invoices
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS status ENUM('pending', 'confirmed', 'delivered', 'cancelled') DEFAULT 'pending' AFTER total_points;

-- اضافه کردن ایندکس status
ALTER TABLE invoices ADD INDEX IF NOT EXISTS idx_status (status);

-- اضافه کردن ستون visit_date_only به جدول visits
ALTER TABLE visits ADD COLUMN IF NOT EXISTS visit_date_only DATE DEFAULT NULL AFTER longitude;

-- بروزرسانی مقادیر موجود
UPDATE visits SET visit_date_only = DATE(visit_date) WHERE visit_date_only IS NULL;

-- اضافه کردن محدودیت یکتایی برای جلوگیری از ویزیت تکراری
-- ALTER TABLE visits ADD UNIQUE INDEX IF NOT EXISTS unique_daily_visit (user_id, customer_id, visit_date_only);

-- تغییر collation برای سازگاری با MySQL 8
ALTER DATABASE pakhsh_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Done!
SELECT 'Database updated successfully!' as message;
