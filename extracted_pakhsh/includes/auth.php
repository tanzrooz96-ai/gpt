<?php
/**
 * سیستم احراز هویت
 */

session_start();

require_once __DIR__ . '/../config/database.php';

class Auth {
    private PDO $db;
    
    public function __construct(?PDO $pdo = null) {
        $this->db = $pdo ?? getDB();
    }
    
    public function login(string $username, string $password): array {
        // بررسی تلاش‌های ناموفق (Brute Force Protection)
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $lockKey = "login_attempts_$ip";
        
        if (isset($_SESSION[$lockKey]) && $_SESSION[$lockKey]['count'] >= 5) {
            $timePassed = time() - $_SESSION[$lockKey]['time'];
            if ($timePassed < 300) { // 5 دقیقه قفل
                $remaining = 300 - $timePassed;
                return ['success' => false, 'message' => "تعداد تلاش‌های ناموفق زیاد است. لطفاً $remaining ثانیه صبر کنید."];
            }
            unset($_SESSION[$lockKey]);
        }
        
        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($password, $user['password'])) {
            // ثبت تلاش ناموفق
            if (!isset($_SESSION[$lockKey])) {
                $_SESSION[$lockKey] = ['count' => 0, 'time' => time()];
            }
            $_SESSION[$lockKey]['count']++;
            $_SESSION[$lockKey]['time'] = time();
            
            return ['success' => false, 'message' => 'نام کاربری یا رمز عبور اشتباه است'];
        }
        
        // تجدید Session ID برای جلوگیری از Session Fixation
        session_regenerate_id(true);
        
        // پاک کردن تلاش‌های ناموفق
        unset($_SESSION[$lockKey]);
        
        // بروزرسانی آخرین ورود
        $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        
        // ذخیره در سشن
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['user_color'] = $user['color_code'];
        $_SESSION['login_time'] = time();
        
        // تولید CSRF Token
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        
        logActivity($user['id'], 'login', ['ip' => $_SERVER['REMOTE_ADDR']]);
        
        return [
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name'],
                'role' => $user['role'],
                'color_code' => $user['color_code'],
                'profile_image' => $user['profile_image']
            ],
            'csrf_token' => $_SESSION['csrf_token']
        ];
    }
    
    public function logout(): void {
        if (isset($_SESSION['user_id'])) {
            logActivity($_SESSION['user_id'], 'logout');
        }
        session_destroy();
    }
    
    public function isLoggedIn(): bool {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['login_time'])) {
            return false;
        }
        
        // بررسی منقضی شدن سشن
        if (time() - $_SESSION['login_time'] > SESSION_LIFETIME) {
            $this->logout();
            return false;
        }
        
        return true;
    }
    
    public function getCurrentUser(): ?array {
        if (!$this->isLoggedIn()) return null;
        
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    }
    
    // alias for getCurrentUser
    public function getUser(): ?array {
        return $this->getCurrentUser();
    }
    
    public function hasRole(string|array $roles): bool {
        if (!$this->isLoggedIn()) return false;
        
        if (is_string($roles)) $roles = [$roles];
        
        return in_array($_SESSION['user_role'], $roles);
    }
    
    public function requireAuth(): void {
        if (!$this->isLoggedIn()) {
            if ($this->isApiRequest()) {
                http_response_code(401);
                die(json_encode(['success' => false, 'message' => 'لطفا وارد شوید']));
            }
            header('Location: login.php');
            exit;
        }
    }
    
    public function requireRole(string|array $roles): void {
        $this->requireAuth();
        
        if (!$this->hasRole($roles)) {
            if ($this->isApiRequest()) {
                http_response_code(403);
                die(json_encode(['success' => false, 'message' => 'شما دسترسی به این بخش را ندارید']));
            }
            header('Location: dashboard.php');
            exit;
        }
    }
    
    private function isApiRequest(): bool {
        return strpos($_SERVER['REQUEST_URI'], '/api/') !== false 
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
    }
    
    public function createUser(array $data): array {
        // بررسی یکتا بودن نام کاربری
        $stmt = $this->db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$data['username']]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'این نام کاربری قبلا ثبت شده است'];
        }
        
        $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT, ['cost' => HASH_COST]);
        
        $stmt = $this->db->prepare("
            INSERT INTO users (username, password, full_name, role, profile_image, color_code, visitor_code, phone, email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        try {
            $stmt->execute([
                $data['username'],
                $hashedPassword,
                $data['full_name'],
                $data['role'],
                $data['profile_image'] ?? null,
                $data['color_code'] ?? '#3B82F6',
                $data['visitor_code'] ?? null,
                $data['phone'] ?? null,
                $data['email'] ?? null
            ]);
            
            $userId = $this->db->lastInsertId();
            logActivity($_SESSION['user_id'] ?? 1, 'create_user', ['new_user_id' => $userId]);
            
            return ['success' => true, 'user_id' => $userId];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطا در ایجاد کاربر'];
        }
    }
    
    public function updateUser(int $userId, array $data): array {
        $updates = [];
        $params = [];
        
        $allowedFields = ['full_name', 'color_code', 'visitor_code', 'phone', 'email', 'profile_image', 'gps_enabled', 'is_active'];
        
        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updates[] = "$field = ?";
                $params[] = $data[$field];
            }
        }
        
        if (isset($data['password']) && !empty($data['password'])) {
            $updates[] = "password = ?";
            $params[] = password_hash($data['password'], PASSWORD_DEFAULT, ['cost' => HASH_COST]);
        }
        
        if (empty($updates)) {
            return ['success' => false, 'message' => 'هیچ تغییری ارسال نشده است'];
        }
        
        $params[] = $userId;
        
        $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        
        try {
            $stmt->execute($params);
            logActivity($_SESSION['user_id'], 'update_user', ['updated_user_id' => $userId]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'خطا در بروزرسانی کاربر'];
        }
    }
    
    public function getUsers(string $role = null): array {
        $sql = "SELECT id, username, full_name, role, profile_image, color_code, visitor_code, phone, email, total_points, gps_enabled, is_active, last_login, created_at FROM users";
        $params = [];
        
        if ($role) {
            $sql .= " WHERE role = ?";
            $params[] = $role;
        }
        
        $sql .= " ORDER BY role, full_name";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    public function getUnreadNotifications(): array {
        if (!$this->isLoggedIn()) return [];
        
        $stmt = $this->db->prepare("
            SELECT n.*, u.full_name as sender_name 
            FROM notifications n
            LEFT JOIN users u ON n.sender_id = u.id
            WHERE (n.user_id = ? OR n.user_id IS NULL)
            AND n.is_read = 0
            ORDER BY n.created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetchAll();
    }
    
    /**
     * دریافت CSRF Token
     */
    public function getCsrfToken(): string {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * بررسی CSRF Token
     */
    public function verifyCsrfToken(string $token): bool {
        if (!isset($_SESSION['csrf_token'])) return false;
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * تولید فیلد Hidden برای CSRF
     */
    public function csrfField(): string {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($this->getCsrfToken()) . '">';
    }
}

$auth = new Auth();
