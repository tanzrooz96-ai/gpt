-- =====================================================
-- سیستم مدیریت عملیات پخش مواد غذایی — اسکیمای دیتابیس
-- MySQL / MariaDB — utf8mb4
-- =====================================================

SET NAMES utf8mb4;
SET time_zone = '+03:30';

-- کاربران (ادمین / سرپرست / کارمند)
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50)      NOT NULL,
  password_hash VARCHAR(255)     NOT NULL,
  full_name     VARCHAR(100)     NOT NULL,
  role          ENUM('admin','supervisor','employee') NOT NULL DEFAULT 'employee',
  is_active     TINYINT(1)       NOT NULL DEFAULT 1,
  created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- لاگ ورود (کی / کِی / از کجا)
CREATE TABLE IF NOT EXISTS login_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED    NULL,
  username   VARCHAR(50)     NOT NULL,
  success    TINYINT(1)      NOT NULL,
  ip         VARCHAR(45)     NULL,
  user_agent VARCHAR(255)    NULL,
  created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ll_user    (user_id, created_at),
  KEY idx_ll_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- لاگ رویدادها و خطاها
CREATE TABLE IF NOT EXISTS event_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED    NULL,
  level      ENUM('info','warning','error') NOT NULL DEFAULT 'info',
  event      VARCHAR(60)     NOT NULL,
  message    VARCHAR(1000)   NOT NULL,
  context    TEXT            NULL,
  ip         VARCHAR(45)     NULL,
  created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_el_created (created_at),
  KEY idx_el_level   (level, created_at),
  KEY idx_el_event   (event, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مشتریان (با اولین فاکتور اتوماتیک ساخته می‌شوند)
CREATE TABLE IF NOT EXISTS customers (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(150) NOT NULL,
  phone      VARCHAR(20)  NULL,
  address    VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cu_name  (name),
  KEY idx_cu_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- کالاها (بدون قیمت ثابت، بدون موجودی — فقط نام/عکس/امتیاز/وضعیت)
CREATE TABLE IF NOT EXISTS products (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(150) NOT NULL,
  image_path VARCHAR(255) NULL,
  points     INT          NOT NULL DEFAULT 1,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pr_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- فاکتورها — رکورد مرکزی همه‌ی انواع کار به‌جز بارگیری (نوع ۴)
-- work_type: 1=ویزیت تلفنی 2=ویزیت حضوری 3=تحویل بار به مشتری
--            5=فروش در مغازه/انبار 6=دریافت بدهی 7=فروش گرم 8=تحویل فاکتور
CREATE TABLE IF NOT EXISTS invoices (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_no        VARCHAR(20)     NULL,
  work_type         TINYINT UNSIGNED NOT NULL,
  customer_id       INT UNSIGNED    NULL,
  employee_id       INT UNSIGNED    NOT NULL,
  status            ENUM('pending','sent','canceled') NOT NULL DEFAULT 'pending',
  requires_approval TINYINT(1)      NOT NULL DEFAULT 0,
  approved_by       INT UNSIGNED    NULL,
  delivery          ENUM('normal','urgent','tomorrow') NOT NULL DEFAULT 'normal',
  total_amount      BIGINT          NOT NULL DEFAULT 0,
  paid_amount       BIGINT          NOT NULL DEFAULT 0,
  debt_amount       BIGINT          NOT NULL DEFAULT 0,
  discount_amount   BIGINT          NOT NULL DEFAULT 0,
  points_total      INT             NOT NULL DEFAULT 0,
  notes             VARCHAR(1000)   NULL,
  idempotency_key   CHAR(36)        NULL,
  created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inv_no   (invoice_no),
  UNIQUE KEY uq_inv_idem (idempotency_key),
  KEY idx_in_emp      (employee_id, created_at),
  KEY idx_in_customer (customer_id, created_at),
  KEY idx_in_status   (status, created_at),
  KEY idx_in_type     (work_type, created_at),
  KEY idx_in_created  (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- اقلام فاکتور (نام و امتیاز کالا در لحظه‌ی ثبت snapshot می‌شود)
CREATE TABLE IF NOT EXISTS invoice_items (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id   BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED    NOT NULL,
  product_name VARCHAR(150)    NOT NULL,
  qty          INT             NOT NULL,
  unit_price   BIGINT          NOT NULL DEFAULT 0,
  line_total   BIGINT          NOT NULL DEFAULT 0,
  points       INT             NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_ii_invoice (invoice_id),
  KEY idx_ii_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- پرداخت‌ها — هم پرداخت فاکتور، هم دریافت بدهی (kind='debt')
CREATE TABLE IF NOT EXISTS payments (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id  BIGINT UNSIGNED NULL,
  customer_id INT UNSIGNED    NULL,
  employee_id INT UNSIGNED    NOT NULL,
  method      ENUM('cash','card','transfer') NOT NULL,
  amount      BIGINT          NOT NULL,
  kind        ENUM('invoice','debt') NOT NULL DEFAULT 'invoice',
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pa_created  (created_at),
  KEY idx_pa_method   (method, created_at),
  KEY idx_pa_customer (customer_id, kind, created_at),
  KEY idx_pa_emp      (employee_id, created_at),
  KEY idx_pa_invoice  (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- بارگیری روزانه (نوع ۴) — مستندسازی ساده، بدون کسری انبار
CREATE TABLE IF NOT EXISTS loadouts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id   INT UNSIGNED    NOT NULL,
  assignee_id   INT UNSIGNED    NULL,
  assignee_name VARCHAR(100)    NOT NULL,
  notes         VARCHAR(1000)   NULL,
  idempotency_key CHAR(36)      NULL,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lo_idem (idempotency_key),
  KEY idx_lo_created (created_at),
  KEY idx_lo_emp     (employee_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loadout_items (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  loadout_id   BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED    NOT NULL,
  product_name VARCHAR(150)    NOT NULL,
  qty          INT             NOT NULL,
  PRIMARY KEY (id),
  KEY idx_li_loadout (loadout_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- تنظیمات (نرخ پورسانت، سوییچ بخش‌ها، سقف تخفیف و ...)
CREATE TABLE IF NOT EXISTS settings (
  skey   VARCHAR(60) NOT NULL,
  svalue TEXT        NULL,
  PRIMARY KEY (skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مقادیر پیش‌فرض تنظیمات
INSERT IGNORE INTO settings (skey, svalue) VALUES
  ('commission_mode',  'flat'),
  ('commission_rate',  '1000'),
  ('commission_tiers', '[]'),
  ('limits_enabled',   '0'),
  ('limit_min_unit_price', '0'),
  ('limit_max_discount',   '0'),
  ('feature_work_1', '1'), ('feature_work_2', '1'),
  ('feature_work_3', '1'), ('feature_work_4', '1'),
  ('feature_work_5', '1'), ('feature_work_6', '1'),
  ('feature_work_7', '1'), ('feature_work_8', '1'),
  ('feature_reports', '1'),
  ('company_name', 'شرکت پخش مواد غذایی');
