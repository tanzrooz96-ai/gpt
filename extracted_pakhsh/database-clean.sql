-- پخش برادران ۳ - Database Schema (نسخه خالی برای نصب تازه)
-- Compatible with MySQL 5.7+ and MySQL 8.0+
-- این فایل فقط ساختار جداول و یک کاربر ادمین پیش‌فرض دارد

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

CREATE DATABASE IF NOT EXISTS pakhsh_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pakhsh_db;

-- جدول کاربران (مدیر، سوپروایزر، ویزیتور)
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'supervisor', 'visitor') NOT NULL,
    profile_image VARCHAR(255) DEFAULT NULL,
    color_code VARCHAR(7) DEFAULT '#3B82F6',
    visitor_code VARCHAR(20) DEFAULT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    total_points INT DEFAULT 0,
    visit_count INT DEFAULT 0,
    invoice_count INT DEFAULT 0,
    gps_enabled TINYINT(1) DEFAULT 1,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    INDEX idx_role (role),
    INDEX idx_active (is_active)
) ENGINE=InnoDB;

-- جدول شهرها
CREATE TABLE cities (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- جدول مناطق
CREATE TABLE regions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    city_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE CASCADE,
    INDEX idx_city (city_id)
) ENGINE=InnoDB;

-- جدول مشتریان
CREATE TABLE customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(20) DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    description TEXT DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    region VARCHAR(100) DEFAULT NULL,
    city_id INT DEFAULT NULL,
    region_id INT DEFAULT NULL,
    customer_type ENUM('retail', 'wholesale', 'restaurant') DEFAULT 'retail',
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    color_status ENUM('white', 'green', 'yellow', 'orange', 'red', 'purple', 'gray') DEFAULT 'gray',
    last_visit DATE DEFAULT NULL,
    last_order DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE SET NULL,
    FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE SET NULL,
    INDEX idx_color (color_status),
    INDEX idx_city (city_id),
    INDEX idx_region (region_id)
) ENGINE=InnoDB;

-- جدول مسیرها
CREATE TABLE routes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT DEFAULT NULL,
    region_id INT DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE SET NULL,
    INDEX idx_active (is_active)
) ENGINE=InnoDB;

-- جدول ارتباط مشتری و مسیر
CREATE TABLE customer_routes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    route_id INT NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_customer_route (customer_id, route_id),
    INDEX idx_route (route_id),
    INDEX idx_order (sort_order)
) ENGINE=InnoDB;

-- جدول کالاها
CREATE TABLE products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    code VARCHAR(50) DEFAULT NULL,
    barcode VARCHAR(50) DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(100) DEFAULT NULL,
    brand VARCHAR(100) DEFAULT NULL,
    unit VARCHAR(50) DEFAULT 'بسته',
    price DECIMAL(15,0) DEFAULT 0,
    stock INT DEFAULT 0,
    min_stock INT DEFAULT 0,
    image VARCHAR(255) DEFAULT NULL,
    points INT DEFAULT 1,
    is_featured TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active),
    INDEX idx_category (category),
    INDEX idx_featured (is_featured)
) ENGINE=InnoDB;

-- جدول برنامه هفتگی
CREATE TABLE weekly_schedules (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    route_id INT NOT NULL,
    day_of_week TINYINT NOT NULL COMMENT '1=شنبه تا 7=جمعه',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_day (user_id, day_of_week),
    INDEX idx_user (user_id),
    INDEX idx_day (day_of_week)
) ENGINE=InnoDB;

-- جدول ویزیت‌ها
CREATE TABLE visits (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    customer_id INT NOT NULL,
    visit_type ENUM('in_person', 'phone') DEFAULT 'in_person',
    result ENUM('ordered', 'no_order') NOT NULL,
    no_order_reason ENUM('closed', 'no_answer', 'has_stock', 'later', 'not_now', 'other') DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    visit_date_only DATE DEFAULT (CURRENT_DATE),
    visit_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_customer (customer_id),
    INDEX idx_date (visit_date),
    UNIQUE KEY unique_daily_visit (user_id, customer_id, visit_date_only)
) ENGINE=InnoDB;

-- جدول فاکتورها
CREATE TABLE invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    customer_id INT NOT NULL,
    visit_id INT DEFAULT NULL,
    total_amount DECIMAL(15,0) DEFAULT 0,
    total_points INT DEFAULT 0,
    status ENUM('pending', 'confirmed', 'delivered', 'cancelled') DEFAULT 'pending',
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_customer (customer_id),
    INDEX idx_date (created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- جدول آیتم‌های فاکتور
CREATE TABLE invoice_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(15,0) NOT NULL,
    points INT DEFAULT 0,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_invoice (invoice_id)
) ENGINE=InnoDB;

-- جدول قوانین امتیازدهی
CREATE TABLE point_rules (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    type ENUM('invoice', 'visit', 'product', 'daily_goal', 'weekly_goal', 'bonus') DEFAULT 'invoice',
    points INT NOT NULL,
    condition_value INT DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type (type),
    INDEX idx_active (is_active)
) ENGINE=InnoDB;

-- جدول تاریخچه امتیازات
CREATE TABLE point_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    points INT NOT NULL,
    type ENUM('earned', 'spent', 'bonus', 'penalty') NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    reference_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_date (created_at)
) ENGINE=InnoDB;

-- جدول فروشگاه امتیازی
CREATE TABLE reward_shop (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    image VARCHAR(255) DEFAULT NULL,
    points_required INT NOT NULL,
    stock INT DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
) ENGINE=InnoDB;

-- جدول خریدهای فروشگاه
CREATE TABLE reward_purchases (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    reward_id INT NOT NULL,
    points_spent INT NOT NULL,
    status ENUM('pending', 'approved', 'delivered', 'rejected') DEFAULT 'pending',
    delivered_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reward_id) REFERENCES reward_shop(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- جدول اعلان‌ها
CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    sender_id INT DEFAULT NULL,
    user_id INT DEFAULT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'alert', 'system', 'message', 'achievement') DEFAULT 'info',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_read (is_read)
) ENGINE=InnoDB;

-- جدول لاگ فعالیت‌ها
CREATE TABLE activity_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_action (action)
) ENGINE=InnoDB;

-- جدول تنظیمات
CREATE TABLE settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ====================================
-- داده‌های ضروری (فقط ادمین پیش‌فرض)
-- ====================================

-- کاربر ادمین پیش‌فرض
-- نام کاربری: admin
-- رمز عبور: admin123
INSERT INTO users (username, password, full_name, role, color_code) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'مدیر سیستم', 'admin', '#EF4444');

-- تنظیمات پیش‌فرض
INSERT INTO settings (setting_key, setting_value) VALUES 
('company_name', 'نام شرکت شما'),
('company_phone', ''),
('company_address', ''),
('default_gps', '1'),
('color_update_interval', '24');

-- قوانین امتیازدهی پیش‌فرض
INSERT INTO point_rules (name, type, points, description) VALUES
('امتیاز ثبت ویزیت', 'visit', 5, 'به ازای هر ویزیت ثبت شده'),
('امتیاز ثبت فاکتور', 'invoice', 10, 'به ازای هر فاکتور ثبت شده');

-- ====================================
-- کالاهای واقعی زمزم و بهنوش
-- استخراج از فاکتور شماره 13511
-- همه کالاها با موجودی 1000 بسته
-- ====================================

INSERT INTO products (code, name, price, stock, unit, category, is_active, points) VALUES
-- نوشابه‌های زمزم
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

-- لیموناد زمزم
('90/0010089', 'لیموناد شیشه زمزم', 3991419, 1000, 'بسته', 'لیموناد', 1, 5),
('90/0010159', 'لیموناد شیشه اصلی 12 عددی', 3986877, 1000, 'باکس', 'لیموناد', 1, 5),
('90/0010077', 'لیموناد زمزم 1 لیتری', 2937099, 1000, 'بسته', 'لیموناد', 1, 4),
('90/0010152', 'لیموناد اصلی 1 لیتری', 2990000, 1000, 'بسته', 'لیموناد', 1, 4),
('90/0010003', 'لیموناد قوطی 24 عددی', 9426912, 1000, 'بسته', 'لیموناد', 1, 10),
('90/0010042', 'زمزم لیموناد پت 330 کوچک 12 عددی', 2794119, 1000, 'بسته', 'لیموناد', 1, 3),

-- آب معدنی
('90/0010004', 'آب معدنی بزرگ 1.5 لیتری زمزم', 790000, 1000, 'بسته', 'آب معدنی', 1, 1),
('90/0010164', 'آب معدنی بهنوش 500 سی سی', 890000, 1000, 'باکس', 'آب معدنی', 1, 1),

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

-- تاک انگور
('90/0010147', 'تاک انگور 1.5 لیتری جدید', 3990000, 1000, 'باکس', 'تاک انگور', 1, 5),
('90/0010056', 'تاک انگور قوطی 24 عددی', 11247849, 1000, 'بسته', 'تاک انگور', 1, 12),

-- انرژی‌زا و استارت
('90/0010005', 'سینرژی آسان باز شو قرمز', 4820520, 1000, 'بسته', 'انرژی‌زا', 1, 6),
('90/0010031', 'استارت شیشه سفید 12 عددی', 4494139, 1000, 'بسته', 'انرژی‌زا', 1, 5),
('90/0010065', 'سینرژی قوطی', 9590000, 1000, 'بسته', 'انرژی‌زا', 1, 10),
('90/0010002', 'استارت سفید قوطی', 7755799, 1000, 'باکس', 'انرژی‌زا', 1, 8),
('90/0010039', 'استارت قوطی مشکی', 7755799, 1000, 'بسته', 'انرژی‌زا', 1, 8),
('90/0010064', 'انرژی سیاه قوطی زمزم 24 عددی', 11220000, 1000, 'بسته', 'انرژی‌زا', 1, 12),
('90/0010062', 'انرژی زمزم صورتی 24 عددی', 8160000, 1000, 'بسته', 'انرژی‌زا', 1, 9),
('90/0010063', 'انرژی سفید افکت 24 عددی', 9971419, 1000, 'بسته', 'انرژی‌زا', 1, 10),

-- ریبورن
('90/0010066', 'ریبورن قوطی آبی', 6976777, 1000, 'بسته', 'ریبورن', 1, 7),

-- ویتامین
('90/0010036', 'ویتامین سی 24 عددی', 9576000, 1000, 'بسته', 'ویتامین', 1, 10),

-- عسل
('90/0010072', 'عسل پمپی 24 عددی', 19198677, 1000, 'بسته', 'عسل', 1, 20),

-- ایراندا
('90/0010043', 'ایراندا سبز 12 عددی', 2167377, 1000, 'بسته', 'ایراندا', 1, 3),
('90/0010030', 'ایراندا زرد پرتقالی', 2890000, 1000, 'بسته', 'ایراندا', 1, 3),
('90/0010081', 'ایراندا کولا', 2594179, 1000, 'بسته', 'ایراندا', 1, 3),
('90/0010835', 'نوشابه خانواده ایراندا کولا', 3070000, 1000, 'باکس', 'ایراندا', 1, 4),
('90/0010836', 'نوشابه خانواده ایراندا پرتقال', 3070000, 1000, 'باکس', 'ایراندا', 1, 4),

-- کاکتوس
('90/0010023', 'کاکتوس 1 لیتری زمزم', 2994269, 1000, 'بسته', 'کاکتوس', 1, 4),

-- زیرو (بدون قند)
('90/0010009', 'نوشابه زیرو قوطی پرتقالی', 7926989, 1000, 'باکس', 'زیرو', 1, 8),
('90/0010175', 'زیرو 300 سی سی کولا 12 عددی', 2586877, 1000, 'باکس', 'زیرو', 1, 3),
('90/0010177', 'قوطی کولا زیرو 24 عددی', 6641520, 1000, 'باکس', 'زیرو', 1, 7),

-- موهیتو و دادلی
('90/0010088', 'موهیتو شیشه بهنوش', 2838729, 1000, 'بسته', 'موهیتو', 1, 3),
('90/0010153', 'دادلی نارگیل شیشه', 2838729, 1000, 'باکس', 'دادلی', 1, 3);

-- پایان فایل - 53 کالای واقعی از فاکتور زمزم وارد شد
