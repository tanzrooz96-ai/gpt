-- =====================================================================
--  سامانه مدیریت عملیات پخش مواد غذایی
--  Schema — MySQL 5.7+ / MariaDB 10.3+  (InnoDB, utf8mb4)
--
--  اصول طراحی:
--   * هر جدولی که رشد روزانه دارد روی (created_at) و کلیدهای پرکاربرد
--     ایندکس ترکیبی دارد تا بعد از سال‌ها و ده‌ها هزار رکورد کند نشود.
--   * مبالغ DECIMAL(15,2) — هرگز FLOAT (خطای گِرد کردن پول).
--   * مانده‌حساب مشتری denormalize شده تا گزارش بدهی بدون aggregate سنگین
--     روی کل تاریخچه ساخته شود؛ ابزار بازمحاسبه در tools/recalc.php هست.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- کاربران و نقش‌ها
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(64)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  full_name      VARCHAR(120) NOT NULL,
  role           ENUM('admin','supervisor','employee') NOT NULL DEFAULT 'employee',
  phone          VARCHAR(20)      DEFAULT NULL,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  must_change_pw TINYINT(1)   NOT NULL DEFAULT 0,
  last_login_at  DATETIME         DEFAULT NULL,
  created_at     DATETIME     NOT NULL,
  updated_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  KEY ix_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ورود ماندگار («مرا به خاطر بسپار») — برای استفاده روزمره در اپ موبایل
CREATE TABLE IF NOT EXISTS auth_tokens (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  selector       CHAR(32)     NOT NULL,
  validator_hash CHAR(64)     NOT NULL,
  expires_at     DATETIME     NOT NULL,
  last_used_at   DATETIME         DEFAULT NULL,
  user_agent     VARCHAR(255)     DEFAULT NULL,
  ip             VARCHAR(45)      DEFAULT NULL,
  created_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_auth_selector (selector),
  KEY ix_auth_user (user_id, expires_at),
  KEY ix_auth_expires (expires_at),
  CONSTRAINT fk_auth_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ثبت مهاجرت‌های اجراشده، تا به‌روزرسانی نسخه‌های بعدی خودکار باشد
CREATE TABLE IF NOT EXISTS migrations (
  name       VARCHAR(160) NOT NULL,
  applied_at DATETIME     NOT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- مشتریان — دیتابیس خالی شروع می‌شود و با ثبت فاکتور پر می‌شود
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS customers (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name            VARCHAR(160) NOT NULL,
  phone           VARCHAR(20)      DEFAULT NULL,
  address         VARCHAR(400)     DEFAULT NULL,
  -- مانده بدهی جاری (مثبت = مشتری بدهکار است)
  balance_due     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  -- تاریخ قدیمی‌ترین بدهی تسویه‌نشده، برای گزارش «از کِی بدهکار است»
  debt_since      DATETIME         DEFAULT NULL,
  last_invoice_at DATETIME         DEFAULT NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by      INT UNSIGNED     DEFAULT NULL,
  created_at      DATETIME     NOT NULL,
  updated_at      DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_customers_name (name(64)),
  KEY ix_customers_phone (phone),
  -- گزارش بدهکاران: فیلتر روی مانده + مرتب‌سازی بر اساس قدمت بدهی
  KEY ix_customers_debt (balance_due, debt_since),
  KEY ix_customers_active_name (is_active, name(48)),
  CONSTRAINT fk_customers_creator FOREIGN KEY (created_by)
    REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- کالاها — بدون قیمت ثابت، بدون موجودی/انبار. فقط نام، عکس، امتیاز.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(160) NOT NULL,
  image_path VARCHAR(255)     DEFAULT NULL,
  points     INT UNSIGNED NOT NULL DEFAULT 1,
  sort_order INT          NOT NULL DEFAULT 0,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_by INT UNSIGNED     DEFAULT NULL,
  created_at DATETIME     NOT NULL,
  updated_at DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_products_active_sort (is_active, sort_order, name(48)),
  KEY ix_products_name (name(64)),
  CONSTRAINT fk_products_creator FOREIGN KEY (created_by)
    REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- فاکتورها — قلب سیستم
--   task_type: 1 ویزیت تلفنی | 2 ویزیت حضوری | 3 تحویل بار به مشتری
--              5 فروش در مغازه/انبار | 6 دریافت پول بابت بدهی
--              7 فروش گرم | 8 تحویل فاکتور به مغازه‌دار
--   (نوع ۴ «تحویل بار به افراد شرکت» فاکتور نیست → جدول loadings)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invoices (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_no       VARCHAR(24)  NOT NULL,
  task_type        TINYINT UNSIGNED NOT NULL,
  customer_id      INT UNSIGNED NOT NULL,
  employee_id      INT UNSIGNED NOT NULL,

  subtotal         DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  discount         DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  total            DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  paid_amount      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  -- مانده این فاکتور که به حساب بدهی مشتری منتقل شده
  balance_due      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  points_earned    INT UNSIGNED NOT NULL DEFAULT 0,

  status           ENUM('pending','shipped','cancelled') NOT NULL DEFAULT 'pending',
  delivery_type    ENUM('normal','urgent','tomorrow') NOT NULL DEFAULT 'normal',
  note             VARCHAR(1000)    DEFAULT NULL,

  -- تایید سرپرست وقتی سقف تخفیف/کف قیمت رد شده باشد
  requires_approval TINYINT(1)  NOT NULL DEFAULT 0,
  approved_by      INT UNSIGNED     DEFAULT NULL,
  approved_at      DATETIME         DEFAULT NULL,

  status_changed_by INT UNSIGNED    DEFAULT NULL,
  status_changed_at DATETIME        DEFAULT NULL,

  -- جلوگیری از ثبت تکراری هنگام sync آفلاین
  idempotency_key  VARCHAR(64)      DEFAULT NULL,
  -- زمانی که کارمند آفلاین ثبت کرده (ممکن است با created_at فرق کند)
  client_created_at DATETIME        DEFAULT NULL,

  created_at       DATETIME     NOT NULL,
  updated_at       DATETIME     NOT NULL,

  PRIMARY KEY (id),
  UNIQUE KEY uq_invoices_no (invoice_no),
  UNIQUE KEY uq_invoices_idem (idempotency_key),
  -- تاریخچه خرید یک مشتری
  KEY ix_invoices_customer (customer_id, created_at),
  -- «کارمند فقط داده خودش را می‌بیند» + گزارش عملکرد کارمند
  KEY ix_invoices_employee (employee_id, created_at),
  -- صف سفارش‌های در دست بررسی برای سرپرست
  KEY ix_invoices_status (status, created_at),
  -- گزارش‌های بازه‌ای روی کل فروش
  KEY ix_invoices_created (created_at),
  KEY ix_invoices_type (task_type, created_at),
  KEY ix_invoices_approval (requires_approval, approved_at),
  CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id)
    REFERENCES customers(id) ON DELETE RESTRICT,
  CONSTRAINT fk_invoices_employee FOREIGN KEY (employee_id)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- اقلام فاکتور — نام و امتیاز کالا snapshot می‌شود تا تغییرات بعدیِ
-- کالا گزارش‌های تاریخی را عوض نکند.
CREATE TABLE IF NOT EXISTS invoice_items (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id   BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED     DEFAULT NULL,
  product_name VARCHAR(160) NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  unit_price   DECIMAL(15,2) NOT NULL,
  line_total   DECIMAL(15,2) NOT NULL,
  points_each  INT UNSIGNED NOT NULL DEFAULT 0,
  points_total INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_items_invoice (invoice_id),
  -- گزارش پرفروش‌ترین کالاها در بازه زمانی
  KEY ix_items_product (product_id, created_at),
  CONSTRAINT fk_items_invoice FOREIGN KEY (invoice_id)
    REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- پرداخت‌ها — چند ردیف برای پرداخت ترکیبی
CREATE TABLE IF NOT EXISTS payments (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id  BIGINT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  method      ENUM('cash','pos','transfer') NOT NULL,
  amount      DECIMAL(15,2) NOT NULL,
  ref_no      VARCHAR(64)      DEFAULT NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_payments_invoice (invoice_id),
  -- گزارش جریان نقدینگی به تفکیک روش در بازه زمانی
  KEY ix_payments_method_date (method, created_at),
  KEY ix_payments_customer (customer_id, created_at),
  KEY ix_payments_employee (employee_id, created_at),
  CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id)
    REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_customer FOREIGN KEY (customer_id)
    REFERENCES customers(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payments_employee FOREIGN KEY (employee_id)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- دفتر حساب مشتری — تاریخچه بدهکار/بستانکار شدن
CREATE TABLE IF NOT EXISTS customer_ledger (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id   INT UNSIGNED NOT NULL,
  invoice_id    BIGINT UNSIGNED  DEFAULT NULL,
  entry_type    ENUM('debt','credit','adjust') NOT NULL,
  amount        DECIMAL(15,2) NOT NULL,
  balance_after DECIMAL(15,2) NOT NULL,
  description   VARCHAR(255)     DEFAULT NULL,
  created_by    INT UNSIGNED     DEFAULT NULL,
  created_at    DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_ledger_customer (customer_id, created_at),
  KEY ix_ledger_invoice (invoice_id),
  CONSTRAINT fk_ledger_customer FOREIGN KEY (customer_id)
    REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_ledger_invoice FOREIGN KEY (invoice_id)
    REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- نوع کار ۴: تحویل بار به افراد شرکت (بارگیری روزانه)
-- صرفاً مستندسازی — هیچ کسری از موجودی و هیچ اثر مالی ندارد.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS loadings (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  loading_no      VARCHAR(24)  NOT NULL,
  -- تحویل‌گیرنده: ویزیتور/راننده
  receiver_id     INT UNSIGNED NOT NULL,
  recorded_by     INT UNSIGNED NOT NULL,
  note            VARCHAR(1000)    DEFAULT NULL,
  total_qty       INT UNSIGNED NOT NULL DEFAULT 0,
  idempotency_key VARCHAR(64)      DEFAULT NULL,
  client_created_at DATETIME       DEFAULT NULL,
  created_at      DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_loadings_no (loading_no),
  UNIQUE KEY uq_loadings_idem (idempotency_key),
  KEY ix_loadings_receiver (receiver_id, created_at),
  KEY ix_loadings_created (created_at),
  CONSTRAINT fk_loadings_receiver FOREIGN KEY (receiver_id)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_loadings_recorder FOREIGN KEY (recorded_by)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loading_items (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  loading_id   BIGINT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED     DEFAULT NULL,
  product_name VARCHAR(160) NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  created_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_loading_items_loading (loading_id),
  KEY ix_loading_items_product (product_id, created_at),
  CONSTRAINT fk_loading_items_loading FOREIGN KEY (loading_id)
    REFERENCES loadings(id) ON DELETE CASCADE,
  CONSTRAINT fk_loading_items_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- تنظیمات — همه چیز از پنل ادمین، هیچ چیز هاردکد
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(64)  NOT NULL,
  setting_value TEXT             DEFAULT NULL,
  updated_by    INT UNSIGNED     DEFAULT NULL,
  updated_at    DATETIME     NOT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول پله‌ای نرخ پورسانت (وقتی commission_mode = tiered)
CREATE TABLE IF NOT EXISTS commission_tiers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  min_points     INT UNSIGNED NOT NULL DEFAULT 0,
  max_points     INT UNSIGNED     DEFAULT NULL,
  rate_per_point DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  sort_order     INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_tiers_sort (sort_order, min_points)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- لاگ‌ها
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED     DEFAULT NULL,
  username   VARCHAR(64)  NOT NULL,
  success    TINYINT(1)   NOT NULL DEFAULT 0,
  reason     VARCHAR(64)      DEFAULT NULL,
  ip         VARCHAR(45)      DEFAULT NULL,
  user_agent VARCHAR(255)     DEFAULT NULL,
  created_at DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_login_user (user_id, created_at),
  KEY ix_login_created (created_at),
  -- محدودسازی تلاش ناموفق (brute force)
  KEY ix_login_attempt (username, success, created_at),
  KEY ix_login_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED     DEFAULT NULL,
  username    VARCHAR(64)      DEFAULT NULL,
  action      VARCHAR(64)  NOT NULL,
  entity      VARCHAR(32)      DEFAULT NULL,
  entity_id   VARCHAR(32)      DEFAULT NULL,
  details     TEXT             DEFAULT NULL,
  ip          VARCHAR(45)      DEFAULT NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit_user (user_id, created_at),
  KEY ix_audit_entity (entity, entity_id),
  KEY ix_audit_created (created_at),
  KEY ix_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS error_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  level      VARCHAR(16)  NOT NULL DEFAULT 'error',
  message    TEXT         NOT NULL,
  file       VARCHAR(255)     DEFAULT NULL,
  line       INT UNSIGNED     DEFAULT NULL,
  trace      TEXT             DEFAULT NULL,
  url        VARCHAR(400)     DEFAULT NULL,
  user_id    INT UNSIGNED     DEFAULT NULL,
  ip         VARCHAR(45)      DEFAULT NULL,
  -- برای گروه‌بندی خطاهای تکراری
  fingerprint CHAR(32)        DEFAULT NULL,
  created_at DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_error_created (created_at),
  KEY ix_error_level (level, created_at),
  KEY ix_error_fingerprint (fingerprint, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- بک‌آپ‌ها
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS backups (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  filename    VARCHAR(160) NOT NULL,
  size_bytes  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  kind        ENUM('auto','manual') NOT NULL DEFAULT 'manual',
  status      ENUM('ok','failed') NOT NULL DEFAULT 'ok',
  message     VARCHAR(500)     DEFAULT NULL,
  created_by  INT UNSIGNED     DEFAULT NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_backups_created (created_at),
  KEY ix_backups_kind (kind, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- شمارنده اتمیک شماره فاکتور — بدون race condition و بدون
-- کوئری MAX() روی جدول بزرگ فاکتورها
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS counters (
  name       VARCHAR(32)  NOT NULL,
  period     VARCHAR(16)  NOT NULL DEFAULT '',
  value      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (name, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
