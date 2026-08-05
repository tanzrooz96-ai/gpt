-- ورود ماندگار («مرا به خاطر بسپار») برای استفاده در اپ موبایل.
-- الگوی selector/validator: selector برای پیدا کردن ردیف (ایندکس‌شده) و
-- validator به‌صورت hash ذخیره می‌شود، پس لو رفتن دیتابیس به تنهایی
-- اجازه ورود نمی‌دهد.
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
