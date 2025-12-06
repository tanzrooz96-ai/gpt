-- پخش برادران ۳ - دیتابیس تستی نسخه 11
-- ساختار کامل با داده‌های تستی

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ساخت دیتابیس
-- CREATE DATABASE IF NOT EXISTS pakhsh_db CHARACTER SET utf8mb4 COLLATE utf8mb4_persian_ci;
-- USE pakhsh_db;

-- جدول کاربران
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `email` VARCHAR(100),
    `role` ENUM('admin', 'supervisor', 'visitor') NOT NULL DEFAULT 'visitor',
    `visitor_code` VARCHAR(20),
    `color_code` VARCHAR(10) DEFAULT '#3B82F6',
    `points` INT DEFAULT 0,
    `total_points` INT DEFAULT 0,
    `level` INT DEFAULT 1,
    `avatar` VARCHAR(255),
    `is_active` TINYINT(1) DEFAULT 1,
    `last_login` DATETIME,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- کاربران پیش‌فرض
INSERT INTO `users` (`username`, `password`, `full_name`, `phone`, `role`, `visitor_code`, `color_code`, `is_active`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'مدیر سیستم', '09121234567', 'admin', NULL, '#6366f1', 1),
('supervisor', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'سوپروایزر اصلی', '09129876543', 'supervisor', 'S001', '#8b5cf6', 1),
('ali', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'علی احمدی', '09131234567', 'visitor', 'V001', '#3b82f6', 1),
('reza', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'رضا محمدی', '09132345678', 'visitor', 'V002', '#22c55e', 1),
('hassan', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'حسن رضایی', '09133456789', 'visitor', 'V003', '#f97316', 1);

-- جدول مشتریان
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `mobile` VARCHAR(20),
    `address` TEXT,
    `city` VARCHAR(100),
    `region` VARCHAR(100),
    `city_id` INT,
    `region_id` INT,
    `latitude` DECIMAL(10, 8),
    `longitude` DECIMAL(11, 8),
    `customer_type` ENUM('retail', 'wholesale', 'restaurant', 'supermarket') DEFAULT 'retail',
    `color_status` ENUM('white', 'green', 'yellow', 'orange', 'red', 'purple', 'gray') DEFAULT 'gray',
    `credit_limit` DECIMAL(15, 0) DEFAULT 0,
    `current_debt` DECIMAL(15, 0) DEFAULT 0,
    `description` TEXT,
    `last_visit` DATE,
    `last_order` DATE,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- مشتریان تستی (25 مشتری)
INSERT INTO `customers` (`name`, `phone`, `address`, `city`, `region`, `customer_type`, `color_status`, `description`) VALUES
('سوپرمارکت رضا', '07633222111', 'خیابان امام خمینی، نبش کوچه ۵', 'بندرلنگه', 'مرکز شهر', 'supermarket', 'green', 'مشتری قدیمی'),
('فروشگاه احمدی', '07633223322', 'خیابان شهید بهشتی، پلاک ۱۲', 'بندرلنگه', 'مرکز شهر', 'retail', 'green', 'سفارش منظم'),
('رستوران دریا', '07633224433', 'بلوار ساحلی، جنب هتل آریا', 'بندرلنگه', 'ساحلی', 'restaurant', 'yellow', 'رستوران بزرگ'),
('سوپر سعید', '07633225544', 'خیابان ولیعصر، بازار بزرگ', 'بندرلنگه', 'بازار', 'supermarket', 'green', 'پرداخت نقدی'),
('مینی مارکت حسین', '07633226655', 'کوچه شهید رجایی، پلاک ۸', 'بندرلنگه', 'مرکز شهر', 'retail', 'yellow', NULL),
('فروشگاه برادران', '07633227766', 'خیابان طالقانی، مجتمع تجاری', 'بندرلنگه', 'مرکز شهر', 'wholesale', 'green', 'عمده فروش'),
('کافه آرام', '07633228877', 'خیابان سعدی، پاساژ گلستان', 'بندرلنگه', 'مرکز شهر', 'restaurant', 'gray', 'مشتری جدید'),
('سوپرمارکت خلیج', '07633229988', 'بلوار خلیج فارس، برج پارس', 'بندرلنگه', 'ساحلی', 'supermarket', 'green', 'خرید هفتگی'),
('بقالی محمود', '07633221100', 'محله قدیم، کوچه مسجد', 'بندرلنگه', 'محله قدیم', 'retail', 'red', 'بدهکار - پیگیری شود'),
('فست فود سلطان', '07633222200', 'خیابان انقلاب، میدان اصلی', 'بندرلنگه', 'مرکز شهر', 'restaurant', 'yellow', NULL),
('هایپر استار', '09171234567', 'میدان امام، مرکز خرید', 'کنگ', 'مرکز شهر', 'supermarket', 'green', 'مشتری خوب'),
('مارکت علی', '09172345678', 'خیابان اصلی، نبش کوچه بازار', 'کنگ', 'بازار', 'retail', 'yellow', NULL),
('رستوران شب‌های کنگ', '09173456789', 'جاده ساحلی، ویلاهای شمالی', 'کنگ', 'ساحلی', 'restaurant', 'green', 'رستوران لوکس'),
('سوپر خانواده', '09174567890', 'بلوار شهید، مجتمع مسکونی', 'کنگ', 'مسکونی', 'supermarket', 'gray', 'مشتری جدید'),
('بقالی حاج رضا', '09175678901', 'محله قدیمی، بازارچه', 'کنگ', 'بازار', 'retail', 'green', 'مشتری قدیمی'),
('فروشگاه ساحل', '09381234567', 'خیابان بندر، اسکله ماهیگیری', 'پارسیان', 'بندر', 'retail', 'yellow', NULL),
('سوپرمارکت شهر', '09382345678', 'میدان مرکزی، پاساژ شهر', 'پارسیان', 'مرکز شهر', 'supermarket', 'green', 'خرید روزانه'),
('رستوران ماهی', '09383456789', 'بلوار دریا، جنب اسکله', 'پارسیان', 'بندر', 'restaurant', 'green', 'رستوران غذای دریایی'),
('مینی مارکت آقایی', '09384567890', 'کوچه ایثار، پلاک ۲۲', 'پارسیان', 'مسکونی', 'retail', 'gray', 'مشتری جدید'),
('هایپر فامیلی', '09385678901', 'خیابان آزادی، مرکز خرید آزادی', 'پارسیان', 'مرکز شهر', 'supermarket', 'yellow', NULL),
('فروشگاه شمس', '07644001122', 'خیابان اصلی، ساختمان شمس', 'بستک', 'مرکز شهر', 'retail', 'green', NULL),
('سوپرمارکت بستک', '07644002233', 'میدان امام، بازار اصلی', 'بستک', 'بازار', 'supermarket', 'green', 'سفارش هفتگی'),
('رستوران سنتی', '07644003344', 'جاده کوهستان، باغات', 'بستک', 'کوهستان', 'restaurant', 'yellow', NULL),
('بقالی قنبری', '07644004455', 'محله قدیم، کوچه مسجد جامع', 'بستک', 'محله قدیم', 'retail', 'red', 'نیاز به پیگیری'),
('فروشگاه موسوی', '07644005566', 'بلوار شهید، مجتمع تجاری', 'بستک', 'مرکز شهر', 'retail', 'gray', 'مشتری جدید');

-- جدول مسیرها
DROP TABLE IF EXISTS `routes`;
CREATE TABLE `routes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `city` VARCHAR(100),
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- مسیرهای تستی
INSERT INTO `routes` (`name`, `description`, `city`) VALUES
('مسیر ۱ - مرکز لنگه', 'مرکز شهر بندرلنگه و بازار اصلی', 'بندرلنگه'),
('مسیر ۲ - ساحلی لنگه', 'بلوار ساحلی و محله‌های نزدیک دریا', 'بندرلنگه'),
('مسیر ۳ - محله قدیم لنگه', 'محله‌های قدیمی و بازارچه‌ها', 'بندرلنگه'),
('مسیر ۴ - کنگ مرکز', 'مرکز شهر کنگ و مناطق تجاری', 'کنگ'),
('مسیر ۵ - کنگ ساحلی', 'مناطق ساحلی و ویلاها', 'کنگ'),
('مسیر ۶ - پارسیان', 'شهر پارسیان و بندر', 'پارسیان'),
('مسیر ۷ - بستک', 'شهر بستک و مناطق اطراف', 'بستک');

-- جدول مشتریان-مسیر
DROP TABLE IF EXISTS `route_customers`;
CREATE TABLE `route_customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `route_id` INT NOT NULL,
    `customer_id` INT NOT NULL,
    `order_num` INT DEFAULT 0,
    FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- اختصاص مشتریان به مسیرها
INSERT INTO `route_customers` (`route_id`, `customer_id`, `order_num`) VALUES
(1, 1, 1), (1, 2, 2), (1, 4, 3), (1, 5, 4), (1, 6, 5), (1, 10, 6),
(2, 3, 1), (2, 7, 2), (2, 8, 3),
(3, 9, 1),
(4, 11, 1), (4, 12, 2), (4, 14, 3),
(5, 13, 1), (5, 15, 2),
(6, 16, 1), (6, 17, 2), (6, 18, 3), (6, 19, 4), (6, 20, 5),
(7, 21, 1), (7, 22, 2), (7, 23, 3), (7, 24, 4), (7, 25, 5);

-- جدول برنامه هفتگی
DROP TABLE IF EXISTS `schedules`;
CREATE TABLE `schedules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `day_of_week` TINYINT NOT NULL COMMENT '0=شنبه تا 6=جمعه',
    `route_id` INT,
    `notes` TEXT,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- برنامه هفتگی تستی
INSERT INTO `schedules` (`user_id`, `day_of_week`, `route_id`, `notes`) VALUES
-- علی احمدی (V001)
(3, 0, 1, 'مسیر مرکز لنگه - شنبه'),
(3, 1, 2, 'مسیر ساحلی - یکشنبه'),
(3, 2, 3, 'محله قدیم - دوشنبه'),
(3, 3, 1, 'تکرار مرکز لنگه'),
(3, 4, 2, 'تکرار ساحلی'),
-- رضا محمدی (V002)
(4, 0, 4, 'کنگ مرکز - شنبه'),
(4, 1, 5, 'کنگ ساحلی - یکشنبه'),
(4, 2, 6, 'پارسیان - دوشنبه'),
(4, 3, 4, 'تکرار کنگ'),
(4, 4, 6, 'تکرار پارسیان'),
-- حسن رضایی (V003)
(5, 0, 7, 'بستک - شنبه'),
(5, 1, 6, 'پارسیان - یکشنبه'),
(5, 2, 7, 'بستک - دوشنبه'),
(5, 3, 6, 'پارسیان'),
(5, 4, 7, 'بستک');

-- جدول کالاها
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `category` VARCHAR(50),
    `unit` VARCHAR(50) DEFAULT 'بسته',
    `price` DECIMAL(15, 0) NOT NULL DEFAULT 0,
    `stock` INT DEFAULT 0,
    `min_stock` INT DEFAULT 10,
    `image` VARCHAR(255),
    `barcode` VARCHAR(50),
    `points` INT DEFAULT 1,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- محصولات واقعی زمزم (53 محصول)
INSERT INTO `products` (`code`, `name`, `price`, `stock`, `unit`, `category`, `is_active`, `points`) VALUES
-- نوشابه
('90/0010019', 'نوستالژی کولا زمزم 35000', 3721499, 1000, 'بسته', 'نوشابه', 1, 5),
('90/0010082', 'نوستالژی زمزم زرد 286', 3721419, 1000, 'بسته', 'نوشابه', 1, 5),
('90/0010041', 'نوشابه 300 کوچک کولا 12 عددی', 2794119, 1000, 'بسته', 'نوشابه', 1, 3),
('90/0010040', 'نوشابه 300 کوچک زرد 12 عددی', 2794119, 1000, 'بسته', 'نوشابه', 1, 3),
('90/0010028', 'نوشابه کولا زمزم خانواده', 3075199, 1000, 'بسته', 'نوشابه', 1, 4),
('90/0010029', 'نوشابه پرتقال 1.5 لیتری', 3075199, 1000, 'بسته', 'نوشابه', 1, 4),
('90/0010176', 'نوشابه 1500 سی سی سبز', 3071419, 1000, 'بسته', 'نوشابه', 1, 4),
('90/0010188', 'نوشابه شاتوت 1500 پت زمزم', 3077399, 1000, 'بسته', 'نوشابه', 1, 4),
('90/0010090', 'نوشابه قوطی کولا زمزم 24 عددی', 8220489, 1000, 'بسته', 'نوشابه', 1, 8),
('90/0010126', 'نوشابه قوطی زرد زمزم 24 عددی', 8958729, 1000, 'بسته', 'نوشابه', 1, 8),

-- لیموناد
('90/0010089', 'لیموناد شیشه زمزم', 3991419, 1000, 'بسته', 'لیموناد', 1, 5),
('90/0010159', 'لیموناد شیشه اصلی 12 عددی', 3986877, 1000, 'باکس', 'لیموناد', 1, 5),
('90/0010077', 'لیموناد زمزم 1 لیتری', 2937099, 1000, 'بسته', 'لیموناد', 1, 4),
('90/0010152', 'لیموناد اصلی 1 لیتری', 2990000, 1000, 'بسته', 'لیموناد', 1, 4),
('90/0010003', 'لیموناد قوطی 24 عددی', 9426912, 1000, 'بسته', 'لیموناد', 1, 10),
('90/0010042', 'زمزم لیموناد پت 330 کوچک 12 عددی', 2794119, 1000, 'بسته', 'لیموناد', 1, 3),

-- دلستر
('90/0010007', 'دلستر تپلی هلو 24 عددی', 9640000, 1000, 'بسته', 'دلستر', 1, 10),
('90/0010008', 'دلستر زنبوری کلاسیک 24 عددی', 6427449, 1000, 'بسته', 'دلستر', 1, 7),
('90/0010136', 'دلستر هلو 1.5 لیتری', 2570940, 1000, 'بسته', 'دلستر', 1, 3),
('90/0010035', 'دلستر کلاسیک 1 لیتری', 3349129, 1000, 'بسته', 'دلستر', 1, 4),
('90/0010059', 'دلستر استوایی قوطی 24 عددی', 7990000, 1000, 'بسته', 'دلستر', 1, 8),
('90/0010131', 'دلستر قدیمی تلخ 12 عددی', 2400000, 1000, 'بسته', 'دلستر', 1, 3),
('90/0010014', 'دلستر تپلی استوایی 24 عددی', 9641040, 1000, 'بسته', 'دلستر', 1, 10),
('90/0010021', 'دلستر استوایی 1 لیتری', 3079869, 1000, 'بسته', 'دلستر', 1, 4),
('90/0010025', 'دلستر آناناس 1.5 لیتری', 3881419, 1000, 'باکس', 'دلستر', 1, 5),
('90/0010011', 'دلستر تپلی لیمو 24 عددی', 9641049, 1000, 'بسته', 'دلستر', 1, 10),
('90/0010808', 'دلستر تپلی انار 24 عددی', 10620000, 1000, 'بسته', 'دلستر', 1, 11),

-- انرژی‌زا
('90/0010005', 'سینرژی آسان باز شو قرمز', 4820520, 1000, 'بسته', 'انرژی‌زا', 1, 6),
('90/0010031', 'استارت شیشه سفید 12 عددی', 4494139, 1000, 'بسته', 'انرژی‌زا', 1, 5),
('90/0010065', 'سینرژی قوطی', 9590000, 1000, 'بسته', 'انرژی‌زا', 1, 10),
('90/0010002', 'استارت سفید قوطی', 7755799, 1000, 'باکس', 'انرژی‌زا', 1, 8),
('90/0010039', 'استارت قوطی مشکی', 7755799, 1000, 'بسته', 'انرژی‌زا', 1, 8),
('90/0010064', 'انرژی سیاه قوطی زمزم 24 عددی', 11220000, 1000, 'بسته', 'انرژی‌زا', 1, 12),
('90/0010062', 'انرژی زمزم صورتی 24 عددی', 8160000, 1000, 'بسته', 'انرژی‌زا', 1, 9),
('90/0010063', 'انرژی سفید افکت 24 عددی', 9971419, 1000, 'بسته', 'انرژی‌زا', 1, 10),

-- تاک انگور
('90/0010125', 'تاک قرمز زمزم پت 1 لیتری', 2720000, 1000, 'بسته', 'آبمیوه', 1, 3),
('90/0010124', 'تاک سفید زمزم پت 1 لیتری', 2720000, 1000, 'بسته', 'آبمیوه', 1, 3),

-- ایراندا
('90/0010048', 'ایراندا شاتوت قوطی 24 عددی', 7091409, 1000, 'بسته', 'ایراندا', 1, 7),
('90/0010056', 'ایراندا پرتقال قوطی 24 عددی', 7091409, 1000, 'بسته', 'ایراندا', 1, 7),
('90/0010143', 'ایراندا بطری 300 شاتوت 12 عددی', 2960000, 1000, 'بسته', 'ایراندا', 1, 4),
('90/0010144', 'ایراندا بطری 300 پرتقال 12 عددی', 2960000, 1000, 'بسته', 'ایراندا', 1, 4),
('90/0010155', 'ایراندا شیشه 200 شاتوت 24 عددی', 5430000, 1000, 'بسته', 'ایراندا', 1, 6),

-- زیرو (بدون قند)
('90/0010180', 'نوشابه زیرو کولا 1500 پت', 3470000, 1000, 'بسته', 'زیرو', 1, 4),
('90/0010181', 'نوشابه زیرو لیمو 1500 پت', 3470000, 1000, 'بسته', 'زیرو', 1, 4),
('90/0010182', 'دلستر زیرو هلو 1500 پت', 3100000, 1000, 'بسته', 'زیرو', 1, 4),

-- سایر محصولات
('90/0010170', 'ریبورن انرژی زا 24 عددی', 8500000, 1000, 'بسته', 'انرژی‌زا', 1, 9),
('90/0010185', 'ویتامین واتر 500 میلی 12 عددی', 3200000, 1000, 'بسته', 'نوشیدنی', 1, 4),
('90/0010190', 'عسل پمپی 24 عددی', 19198677, 1000, 'بسته', 'عسل', 1, 20),
('90/0010200', 'کاکتوس سبز 250 میلی 24 عددی', 4500000, 1000, 'بسته', 'نوشیدنی', 1, 5),
('90/0010205', 'موهیتو لیمو نعنا 330 میلی 12 عددی', 3800000, 1000, 'بسته', 'نوشیدنی', 1, 4),
('90/0010210', 'دادلی 1.5 لیتری توت فرنگی', 2900000, 1000, 'بسته', 'نوشیدنی', 1, 3),
('90/0010215', 'آب معدنی 1.5 لیتری 6 عددی', 790000, 1000, 'بسته', 'آب معدنی', 1, 1),
('90/0010216', 'آب معدنی 500 میلی 12 عددی', 850000, 1000, 'بسته', 'آب معدنی', 1, 1);

-- جدول فاکتورها
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(50) NOT NULL UNIQUE,
    `customer_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `visit_id` INT,
    `total_amount` DECIMAL(15, 0) DEFAULT 0,
    `discount_amount` DECIMAL(15, 0) DEFAULT 0,
    `tax_amount` DECIMAL(15, 0) DEFAULT 0,
    `final_amount` DECIMAL(15, 0) DEFAULT 0,
    `paid_amount` DECIMAL(15, 0) DEFAULT 0,
    `status` ENUM('pending', 'confirmed', 'delivered', 'cancelled') DEFAULT 'pending',
    `payment_status` ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول آیتم‌های فاکتور
DROP TABLE IF EXISTS `invoice_items`;
CREATE TABLE `invoice_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `invoice_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `unit_price` DECIMAL(15, 0) NOT NULL,
    `total_price` DECIMAL(15, 0) NOT NULL,
    `discount` DECIMAL(15, 0) DEFAULT 0,
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول ویزیت‌ها
DROP TABLE IF EXISTS `visits`;
CREATE TABLE `visits` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `visit_date` DATETIME NOT NULL,
    `visit_type` ENUM('in_person', 'phone') DEFAULT 'in_person',
    `result` ENUM('ordered', 'no_order', 'not_available') DEFAULT 'no_order',
    `no_order_reason` VARCHAR(100),
    `latitude` DECIMAL(10, 8),
    `longitude` DECIMAL(11, 8),
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول نوتیفیکیشن‌ها
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT,
    `type` ENUM('info', 'success', 'warning', 'error', 'message') DEFAULT 'info',
    `is_read` TINYINT(1) DEFAULT 0,
    `link` VARCHAR(255),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول جوایز
DROP TABLE IF EXISTS `rewards`;
CREATE TABLE `rewards` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `points_required` INT NOT NULL,
    `stock` INT DEFAULT 0,
    `image` VARCHAR(255),
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جوایز نمونه
INSERT INTO `rewards` (`name`, `description`, `points_required`, `stock`) VALUES
('کارت هدیه ۵۰۰ هزار تومانی', 'کارت هدیه قابل استفاده در فروشگاه‌ها', 500, 10),
('ساعت هوشمند', 'ساعت هوشمند شیائومی', 1500, 5),
('گوشی موبایل', 'گوشی سامسونگ A54', 5000, 2),
('تبلت', 'تبلت سامسونگ Tab A8', 3500, 3),
('هدفون بلوتوث', 'هدفون JBL', 800, 8);

-- جدول درخواست جوایز
DROP TABLE IF EXISTS `reward_requests`;
CREATE TABLE `reward_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `reward_id` INT NOT NULL,
    `points_used` INT NOT NULL,
    `status` ENUM('pending', 'approved', 'delivered', 'rejected') DEFAULT 'pending',
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`reward_id`) REFERENCES `rewards`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول تنظیمات
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `key_name` VARCHAR(100) NOT NULL UNIQUE,
    `value` TEXT,
    `description` VARCHAR(255),
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- تنظیمات پیش‌فرض
INSERT INTO `settings` (`key_name`, `value`, `description`) VALUES
('company_name', 'پخش برادران ۳', 'نام شرکت'),
('company_phone', '07633221100', 'تلفن شرکت'),
('company_address', 'بندرلنگه، خیابان اصلی', 'آدرس شرکت'),
('invoice_prefix', 'INV-', 'پیشوند فاکتور'),
('points_per_package', '1', 'امتیاز به ازای هر بسته'),
('min_order_packages', '5', 'حداقل بسته برای سفارش'),
('gps_required', '1', 'الزام ثبت موقعیت'),
('working_days', '0,1,2,3,4', 'روزهای کاری (0=شنبه)'),
('default_color', 'gray', 'رنگ پیش‌فرض مشتری جدید');

-- جدول لاگ فعالیت‌ها
DROP TABLE IF EXISTS `activity_logs`;
CREATE TABLE `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50),
    `entity_id` INT,
    `details` TEXT,
    `ip_address` VARCHAR(45),
    `user_agent` VARCHAR(255),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

-- جدول شهرها (اختیاری)
DROP TABLE IF EXISTS `cities`;
CREATE TABLE `cities` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `province` VARCHAR(100),
    `is_active` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

INSERT INTO `cities` (`name`, `province`) VALUES
('بندرلنگه', 'هرمزگان'),
('کنگ', 'هرمزگان'),
('پارسیان', 'هرمزگان'),
('بستک', 'هرمزگان'),
('بندرعباس', 'هرمزگان');

-- جدول مناطق (اختیاری)
DROP TABLE IF EXISTS `regions`;
CREATE TABLE `regions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `city_id` INT,
    `name` VARCHAR(100) NOT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    FOREIGN KEY (`city_id`) REFERENCES `cities`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;

INSERT INTO `regions` (`city_id`, `name`) VALUES
(1, 'مرکز شهر'), (1, 'ساحلی'), (1, 'بازار'), (1, 'محله قدیم'),
(2, 'مرکز شهر'), (2, 'ساحلی'), (2, 'بازار'), (2, 'مسکونی'),
(3, 'مرکز شهر'), (3, 'بندر'), (3, 'مسکونی'),
(4, 'مرکز شهر'), (4, 'بازار'), (4, 'کوهستان'), (4, 'محله قدیم');

SET FOREIGN_KEY_CHECKS = 1;

-- ===================================
-- رمز عبور پیش‌فرض همه کاربران: password
-- ===================================
