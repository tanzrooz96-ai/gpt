-- پخش برادران ۳ - Database Schema
-- Compatible with MySQL 5.7+ and MySQL 8.0+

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
    city_id INT DEFAULT NULL,
    region_id INT DEFAULT NULL,
    customer_type ENUM('retail', 'wholesale', 'restaurant') DEFAULT 'retail',
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    color_status ENUM('white', 'green', 'yellow', 'orange', 'red', 'purple') DEFAULT 'white',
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
    unit ENUM('عدد', 'بسته', 'کارتن', 'شرینک', 'کیلو') DEFAULT 'عدد',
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
    -- جلوگیری از ثبت دو ویزیت در یک روز برای همان مشتری توسط همان ویزیتور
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
    type ENUM('invoice', 'product', 'daily_goal', 'weekly_goal', 'bonus') DEFAULT 'invoice',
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
-- داده‌های اولیه
-- ====================================

-- کاربر ادمین (رمز: admin123)
INSERT INTO users (username, password, full_name, role, color_code) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'مدیر سیستم', 'admin', '#EF4444');

-- سوپروایزر نمونه (رمز: admin123)
INSERT INTO users (username, password, full_name, role, color_code, visitor_code) VALUES 
('supervisor', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'سوپروایزر نمونه', 'supervisor', '#F59E0B', 'SUP001');

-- ویزیتور نمونه (رمز: admin123)
INSERT INTO users (username, password, full_name, role, color_code, visitor_code, total_points) VALUES 
('visitor', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'ویزیتور نمونه', 'visitor', '#3B82F6', 'VIS001', 50);

-- شهرها
INSERT INTO cities (name) VALUES 
('بندرلنگه'),
('بندرعباس'),
('قشم'),
('کیش');

-- مناطق
INSERT INTO regions (city_id, name) VALUES 
(1, 'مرکز شهر'),
(1, 'جاده ساحلی'),
(1, 'بستانه'),
(1, 'کنگ'),
(2, 'مرکز شهر'),
(2, 'شهرک صنعتی');

-- تنظیمات
INSERT INTO settings (setting_key, setting_value) VALUES 
('company_name', 'پخش برادران ۳'),
('company_phone', ''),
('company_address', 'بندرلنگه'),
('default_gps', '1'),
('color_update_interval', '24');

-- قوانین امتیازدهی پیش‌فرض
INSERT INTO point_rules (name, type, points, description) VALUES
('امتیاز هر فاکتور', 'invoice', 1, 'به ازای هر فاکتور ثبت شده'),
('هدف روزانه ۱۰ فاکتور', 'daily_goal', 10, 'اگر ۱۰ فاکتور در روز ثبت شود');

-- مسیرهای نمونه
INSERT INTO routes (name, description, region_id) VALUES
('مسیر مرکزی', 'مسیر مرکز شهر بندرلنگه', 1),
('مسیر ساحلی', 'مسیر جاده ساحلی', 2),
('مسیر بستانه', 'مسیر روستای بستانه', 3);

-- مشتریان نمونه
INSERT INTO customers (name, phone, address, city_id, region_id, customer_type, color_status) VALUES
('سوپرمارکت علی', '09121234567', 'خیابان امام، پلاک ۱۲', 1, 1, 'retail', 'green'),
('فروشگاه احمدی', '09129876543', 'خیابان شهید بهشتی', 1, 1, 'retail', 'white'),
('رستوران ساحل', '09361112233', 'جاده ساحلی', 1, 2, 'restaurant', 'yellow'),
('عمده فروشی محمدی', '09127778899', 'بازار بزرگ', 1, 1, 'wholesale', 'green'),
('مینی مارکت رضایی', '09123334455', 'کوچه گل', 1, 1, 'retail', 'white');

-- اختصاص مشتری به مسیر
INSERT INTO customer_routes (customer_id, route_id, sort_order) VALUES
(1, 1, 1),
(2, 1, 2),
(4, 1, 3),
(5, 1, 4),
(3, 2, 1);

-- برنامه هفتگی ویزیتور
INSERT INTO weekly_schedules (user_id, route_id, day_of_week) VALUES
(3, 1, 1),
(3, 2, 2),
(3, 1, 3),
(3, 2, 4),
(3, 3, 5);

-- کالاهای نمونه (زمزم و بهنوش)
INSERT INTO products (name, code, category, brand, unit, price, stock, min_stock, points, is_featured) VALUES
('نوشابه زمزم قوطی', 'ZAM-001', 'نوشابه', 'زمزم', 'عدد', 25000, 500, 100, 1, 1),
('نوشابه زمزم خانواده', 'ZAM-002', 'نوشابه', 'زمزم', 'عدد', 45000, 300, 50, 2, 1),
('دوغ بهنوش کوچک', 'BEH-001', 'دوغ', 'بهنوش', 'عدد', 15000, 400, 80, 1, 0),
('دوغ بهنوش خانواده', 'BEH-002', 'دوغ', 'بهنوش', 'عدد', 35000, 200, 40, 2, 1),
('آب معدنی زمزم', 'ZAM-003', 'آب', 'زمزم', 'بسته', 85000, 150, 30, 1, 0),
('نوشابه انرژی‌زا', 'ZAM-004', 'انرژی‌زا', 'زمزم', 'عدد', 55000, 100, 20, 3, 1);

-- جوایز فروشگاه امتیازی
INSERT INTO reward_shop (title, description, points_required, stock) VALUES
('کارت هدیه ۵۰ هزار تومانی', 'کارت هدیه قابل استفاده در فروشگاه‌های زنجیره‌ای', 100, 10),
('ساعت هوشمند', 'ساعت هوشمند مدل Mi Band', 500, 5),
('یک روز مرخصی', 'مرخصی با حقوق یک روزه', 200, NULL);
