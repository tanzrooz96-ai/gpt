<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'مدیریت مشتریان';
$currentPage = 'customers';

$message = '';
$error = '';

// Fetch cities and regions for filters
$cities = $pdo->query("SELECT * FROM cities ORDER BY name")->fetchAll();
$regions = $pdo->query("SELECT r.*, c.name as city_name FROM regions r JOIN cities c ON r.city_id = c.id ORDER BY c.name, r.name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $cityId = (int)($_POST['city_id'] ?? 0);
        $regionId = (int)($_POST['region_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $error = 'نام مشتری الزامی است';
        } else {
            $stmt = $pdo->prepare("INSERT INTO customers (name, phone, address, city_id, region_id, description) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt->execute([$name, $phone, $address, $cityId ?: null, $regionId ?: null, $description])) {
                $message = 'مشتری با موفقیت اضافه شد';
                logActivity($pdo, $user['id'], 'customer_created', 'مشتری جدید: ' . $name);
            } else {
                $error = 'خطا در ثبت';
            }
        }
    } elseif ($action === 'edit') {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $cityId = (int)($_POST['city_id'] ?? 0);
        $regionId = (int)($_POST['region_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        
        $stmt = $pdo->prepare("UPDATE customers SET name = ?, phone = ?, address = ?, city_id = ?, region_id = ?, description = ? WHERE id = ?");
        if ($stmt->execute([$name, $phone, $address, $cityId ?: null, $regionId ?: null, $description, $customerId])) {
            $message = 'اطلاعات بروزرسانی شد';
        } else {
            $error = 'خطا در بروزرسانی';
        }
    } elseif ($action === 'delete') {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
        if ($stmt->execute([$customerId])) {
            $message = 'مشتری حذف شد';
        } else {
            $error = 'خطا در حذف';
        }
    } elseif ($action === 'import') {
        $importData = $_POST['import_data'] ?? '';
        $format = $_POST['format'] ?? 'json';
        
        try {
            $customers = [];
            if ($format === 'json') {
                $decoded = json_decode($importData, true);
                if ($decoded === null) {
                    throw new Exception('فرمت JSON نامعتبر است');
                }
                // Support both flat array and nested "customers" key
                if (isset($decoded['customers']) && is_array($decoded['customers'])) {
                    $customers = $decoded['customers'];
                } elseif (is_array($decoded) && isset($decoded[0])) {
                    $customers = $decoded;
                } else {
                    throw new Exception('فرمت JSON نامعتبر است. باید آرایه‌ای از مشتریان باشد.');
                }
            } else {
                // CSV format
                $lines = explode("\n", trim($importData));
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    $parts = str_getcsv($line);
                    if (count($parts) >= 1 && !empty(trim($parts[0]))) {
                        $customers[] = [
                            'name' => trim($parts[0] ?? ''),
                            'phone' => trim($parts[1] ?? ''),
                            'address' => trim($parts[2] ?? ''),
                            'city' => trim($parts[3] ?? ''),
                            'region' => trim($parts[4] ?? ''),
                            'description' => trim($parts[5] ?? '')
                        ];
                    }
                }
            }
            
            if (empty($customers)) {
                throw new Exception('هیچ مشتری‌ای برای وارد کردن یافت نشد');
            }
            
            $imported = 0;
            $cityCache = [];
            $regionCache = [];
            
            foreach ($customers as $c) {
                if (empty($c['name'])) continue;
                
                $cityId = null;
                $regionId = null;
                
                // Handle city
                if (!empty($c['city'])) {
                    if (!isset($cityCache[$c['city']])) {
                        $stmt = $pdo->prepare("SELECT id FROM cities WHERE name = ?");
                        $stmt->execute([$c['city']]);
                        $city = $stmt->fetch();
                        if ($city) {
                            $cityCache[$c['city']] = $city['id'];
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO cities (name) VALUES (?)");
                            $stmt->execute([$c['city']]);
                            $cityCache[$c['city']] = $pdo->lastInsertId();
                        }
                    }
                    $cityId = $cityCache[$c['city']];
                }
                
                // Handle region
                if (!empty($c['region']) && $cityId) {
                    $key = $cityId . '-' . $c['region'];
                    if (!isset($regionCache[$key])) {
                        $stmt = $pdo->prepare("SELECT id FROM regions WHERE name = ? AND city_id = ?");
                        $stmt->execute([$c['region'], $cityId]);
                        $region = $stmt->fetch();
                        if ($region) {
                            $regionCache[$key] = $region['id'];
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO regions (name, city_id) VALUES (?, ?)");
                            $stmt->execute([$c['region'], $cityId]);
                            $regionCache[$key] = $pdo->lastInsertId();
                        }
                    }
                    $regionId = $regionCache[$key];
                }
                
                $stmt = $pdo->prepare("INSERT INTO customers (name, phone, address, city_id, region_id, description) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $c['name'],
                    $c['phone'] ?? '',
                    $c['address'] ?? '',
                    $cityId,
                    $regionId,
                    $c['description'] ?? ''
                ]);
                $imported++;
            }
            
            $message = toPersianNum($imported) . ' مشتری با موفقیت وارد شد';
            logActivity($pdo, $user['id'], 'customers_imported', $imported . ' مشتری وارد شد');
        } catch (Exception $e) {
            $error = 'خطا در پردازش: ' . $e->getMessage();
        }
    } elseif ($action === 'add_city') {
        $cityName = trim($_POST['city_name'] ?? '');
        if ($cityName) {
            $stmt = $pdo->prepare("INSERT INTO cities (name) VALUES (?)");
            $stmt->execute([$cityName]);
            $message = 'شهر اضافه شد';
        }
    } elseif ($action === 'add_region') {
        $regionName = trim($_POST['region_name'] ?? '');
        $cityId = (int)($_POST['city_id'] ?? 0);
        if ($regionName && $cityId) {
            $stmt = $pdo->prepare("INSERT INTO regions (name, city_id) VALUES (?, ?)");
            $stmt->execute([$regionName, $cityId]);
            $message = 'منطقه اضافه شد';
        }
    }
    
    // Refresh cities and regions
    $cities = $pdo->query("SELECT * FROM cities ORDER BY name")->fetchAll();
    $regions = $pdo->query("SELECT r.*, c.name as city_name FROM regions r JOIN cities c ON r.city_id = c.id ORDER BY c.name, r.name")->fetchAll();
}

// Filters
$filterCity = (int)($_GET['city'] ?? 0);
$filterRegion = (int)($_GET['region'] ?? 0);
$filterColor = $_GET['color'] ?? '';
$search = trim($_GET['search'] ?? '');

// Build query
$sql = "SELECT c.*, 
        ct.name as city_name, 
        r.name as region_name,
        GROUP_CONCAT(DISTINCT rt.name SEPARATOR '، ') as routes
        FROM customers c
        LEFT JOIN cities ct ON c.city_id = ct.id
        LEFT JOIN regions r ON c.region_id = r.id
        LEFT JOIN customer_routes cr ON c.id = cr.customer_id
        LEFT JOIN routes rt ON cr.route_id = rt.id
        WHERE 1=1";
$params = [];

if ($filterCity) {
    $sql .= " AND c.city_id = ?";
    $params[] = $filterCity;
}
if ($filterRegion) {
    $sql .= " AND c.region_id = ?";
    $params[] = $filterRegion;
}
if ($filterColor) {
    $sql .= " AND c.color_status = ?";
    $params[] = $filterColor;
}
if ($search) {
    $sql .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.address LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " GROUP BY c.id ORDER BY c.name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

// Stats
$stats = $pdo->query("SELECT color_status, COUNT(*) as count FROM customers GROUP BY color_status")->fetchAll(PDO::FETCH_KEY_PAIR);

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>مدیریت مشتریان</h1>
    <div class="header-actions">
        <button class="btn btn-secondary" onclick="openImportModal()">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            ورود دسته‌ای
        </button>
        <button class="btn btn-primary" onclick="openAddModal()">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            افزودن مشتری
        </button>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Stats Cards -->
<div class="color-stats">
    <div class="color-stat white">
        <span class="color-dot"></span>
        <span>سفید: <?= toPersianNum($stats['white'] ?? 0) ?></span>
    </div>
    <div class="color-stat green">
        <span class="color-dot"></span>
        <span>سبز: <?= toPersianNum($stats['green'] ?? 0) ?></span>
    </div>
    <div class="color-stat yellow">
        <span class="color-dot"></span>
        <span>زرد: <?= toPersianNum($stats['yellow'] ?? 0) ?></span>
    </div>
    <div class="color-stat orange">
        <span class="color-dot"></span>
        <span>نارنجی: <?= toPersianNum($stats['orange'] ?? 0) ?></span>
    </div>
    <div class="color-stat red">
        <span class="color-dot"></span>
        <span>قرمز: <?= toPersianNum($stats['red'] ?? 0) ?></span>
    </div>
    <div class="color-stat purple">
        <span class="color-dot"></span>
        <span>بنفش: <?= toPersianNum($stats['purple'] ?? 0) ?></span>
    </div>
</div>

<!-- Filters -->
<div class="card filter-card">
    <form method="GET" class="filter-form">
        <div class="form-group">
            <select name="city" class="form-control" onchange="updateRegions(this.value)">
                <option value="">همه شهرها</option>
                <?php foreach ($cities as $city): ?>
                <option value="<?= $city['id'] ?>" <?= $filterCity == $city['id'] ? 'selected' : '' ?>><?= htmlspecialchars($city['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <select name="region" id="regionSelect" class="form-control">
                <option value="">همه مناطق</option>
                <?php foreach ($regions as $region): ?>
                <option value="<?= $region['id'] ?>" data-city="<?= $region['city_id'] ?>" <?= $filterRegion == $region['id'] ? 'selected' : '' ?>><?= htmlspecialchars($region['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <select name="color" class="form-control">
                <option value="">همه رنگ‌ها</option>
                <option value="white" <?= $filterColor === 'white' ? 'selected' : '' ?>>سفید</option>
                <option value="green" <?= $filterColor === 'green' ? 'selected' : '' ?>>سبز</option>
                <option value="yellow" <?= $filterColor === 'yellow' ? 'selected' : '' ?>>زرد</option>
                <option value="orange" <?= $filterColor === 'orange' ? 'selected' : '' ?>>نارنجی</option>
                <option value="red" <?= $filterColor === 'red' ? 'selected' : '' ?>>قرمز</option>
                <option value="purple" <?= $filterColor === 'purple' ? 'selected' : '' ?>>بنفش</option>
            </select>
        </div>
        <div class="form-group search-group">
            <input type="text" name="search" class="form-control" placeholder="جستجو..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <button type="submit" class="btn btn-primary">فیلتر</button>
        <a href="customers.php" class="btn btn-secondary">پاک کردن</a>
    </form>
</div>

<!-- Customers Grid -->
<div class="customers-grid">
    <?php foreach ($customers as $c): 
        $colorStatus = $c['color_status'] ?: 'white';
    ?>
    <div class="customer-card status-<?= $colorStatus ?>">
        <div class="customer-header">
            <h4><?= htmlspecialchars($c['name']) ?></h4>
            <div class="customer-actions">
                <button class="btn-icon info" onclick="showHistory(<?= $c['id'] ?>)" title="تاریخچه خرید">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <polyline points="12 6 12 12 16 14"/>
                    </svg>
                </button>
                <button class="btn-icon" onclick='openEditCustomerModal(<?= json_encode($c) ?>)'>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                    </svg>
                </button>
                <button class="btn-icon danger" onclick="confirmDeleteCustomer(<?= $c['id'] ?>, '<?= htmlspecialchars(addslashes($c['name'])) ?>')">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                    </svg>
                </button>
            </div>
        </div>
        <div class="customer-info">
            <?php if ($c['phone']): ?>
            <div class="info-row">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                </svg>
                <span><?= htmlspecialchars($c['phone']) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($c['city_name']): ?>
            <div class="info-row">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                </svg>
                <span><?= htmlspecialchars($c['city_name']) ?><?= $c['region_name'] ? ' - ' . htmlspecialchars($c['region_name']) : '' ?></span>
            </div>
            <?php endif; ?>
            <?php if ($c['routes']): ?>
            <div class="info-row routes">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="M2 12h20"/>
                </svg>
                <span><?= htmlspecialchars($c['routes']) ?></span>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($c['last_visit']): ?>
        <div class="customer-footer">
            آخرین ویزیت: <?= jdate('Y/m/d', strtotime($c['last_visit'])) ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<?php if (empty($customers)): ?>
<div class="empty-state">
    <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">
        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
        <circle cx="9" cy="7" r="4"/>
        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
    </svg>
    <p>مشتری‌ای یافت نشد</p>
</div>
<?php endif; ?>

<!-- Add Customer Modal -->
<div class="modal" id="addModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>افزودن مشتری جدید</h3>
            <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="modal-body">
                <div class="form-group">
                    <label>نام مشتری *</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>شماره تماس</label>
                    <input type="tel" name="phone" class="form-control">
                </div>
                <div class="form-group">
                    <label>آدرس</label>
                    <textarea name="address" class="form-control" rows="2"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>شهر</label>
                        <select name="city_id" class="form-control" onchange="filterRegionsForForm(this.value, 'add_region_id')">
                            <option value="">انتخاب کنید</option>
                            <?php foreach ($cities as $city): ?>
                            <option value="<?= $city['id'] ?>"><?= htmlspecialchars($city['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>منطقه</label>
                        <select name="region_id" id="add_region_id" class="form-control">
                            <option value="">انتخاب کنید</option>
                            <?php foreach ($regions as $region): ?>
                            <option value="<?= $region['id'] ?>" data-city="<?= $region['city_id'] ?>"><?= htmlspecialchars($region['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>توضیحات</label>
                    <textarea name="description" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Customer Modal -->
<div class="modal" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>ویرایش مشتری</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="customer_id" id="edit_customer_id">
            <div class="modal-body">
                <div class="form-group">
                    <label>نام مشتری *</label>
                    <input type="text" name="name" id="edit_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>شماره تماس</label>
                    <input type="tel" name="phone" id="edit_phone" class="form-control">
                </div>
                <div class="form-group">
                    <label>آدرس</label>
                    <textarea name="address" id="edit_address" class="form-control" rows="2"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>شهر</label>
                        <select name="city_id" id="edit_city_id" class="form-control" onchange="filterRegionsForForm(this.value, 'edit_region_id')">
                            <option value="">انتخاب کنید</option>
                            <?php foreach ($cities as $city): ?>
                            <option value="<?= $city['id'] ?>"><?= htmlspecialchars($city['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>منطقه</label>
                        <select name="region_id" id="edit_region_id" class="form-control">
                            <option value="">انتخاب کنید</option>
                            <?php foreach ($regions as $region): ?>
                            <option value="<?= $region['id'] ?>" data-city="<?= $region['city_id'] ?>"><?= htmlspecialchars($region['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>توضیحات</label>
                    <textarea name="description" id="edit_description" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">بروزرسانی</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Modal -->
<div class="modal" id="importModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3>ورود دسته‌ای مشتریان</h3>
            <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="import">
            <div class="modal-body">
                <div class="tabs">
                    <button type="button" class="tab active" onclick="switchTab(this, 'json')">JSON</button>
                    <button type="button" class="tab" onclick="switchTab(this, 'csv')">CSV</button>
                </div>
                <div class="form-group">
                    <select name="format" id="importFormat" class="form-control">
                        <option value="json">JSON</option>
                        <option value="csv">CSV</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>داده‌ها</label>
                    <textarea name="import_data" id="importData" class="form-control" rows="10" placeholder='[{"name":"فروشگاه احمدی","phone":"09123456789","address":"خیابان اصلی","city":"بندرلنگه","region":"مرکز"}]'></textarea>
                </div>
                <div class="import-help">
                    <strong>فرمت JSON:</strong>
                    <pre>[{"name":"نام","phone":"شماره","address":"آدرس","city":"شهر","region":"منطقه","description":"توضیح"}]</pre>
                    <strong>فرمت CSV:</strong>
                    <pre>نام,شماره,آدرس,شهر,منطقه,توضیح</pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">وارد کردن</button>
            </div>
        </form>
    </div>
</div>

<!-- History Modal -->
<div class="modal" id="historyModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3 id="historyModalTitle">تاریخچه خرید</h3>
            <button class="modal-close" onclick="closeModal('historyModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div id="historyStats" class="history-stats"></div>
            <div id="historyList" class="history-list">
                <div class="loading-spinner">در حال بارگذاری...</div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="customer_id" id="delete_customer_id">
</form>

<script>
// نمایش تاریخچه خرید مشتری
async function showHistory(customerId) {
    const modal = document.getElementById('historyModal');
    const statsDiv = document.getElementById('historyStats');
    const listDiv = document.getElementById('historyList');
    
    modal.classList.add('active');
    listDiv.innerHTML = '<div class="loading-spinner">در حال بارگذاری...</div>';
    statsDiv.innerHTML = '';
    
    try {
        const resp = await fetch('api/customer-history.php?customer_id=' + customerId + '&limit=5');
        const data = await resp.json();
        
        if (!data.success) {
            listDiv.innerHTML = '<div class="empty-state">خطا در دریافت اطلاعات</div>';
            return;
        }
        
        document.getElementById('historyModalTitle').textContent = 'تاریخچه خرید: ' + data.customer.name;
        
        // آمار
        statsDiv.innerHTML = `
            <div class="stat-item">
                <span class="stat-value">${toPersian(data.stats.total_orders)}</span>
                <span class="stat-label">کل سفارش‌ها</span>
            </div>
            <div class="stat-item success">
                <span class="stat-value">${toPersian(data.stats.total_qty)}</span>
                <span class="stat-label">کل بسته‌ها</span>
            </div>
            <div class="stat-item">
                <span class="stat-value">${data.stats.last_order || '-'}</span>
                <span class="stat-label">آخرین خرید</span>
            </div>
        `;
        
        // لیست خریدها
        if (data.history.length === 0) {
            listDiv.innerHTML = '<div class="empty-state">هنوز خریدی ثبت نشده</div>';
            return;
        }
        
        let html = '';
        data.history.forEach(inv => {
            const itemsHtml = inv.items.map(item => 
                `<span class="item-tag">${item.name} × ${toPersian(item.qty)}</span>`
            ).join('');
            
            html += `
                <div class="history-item">
                    <div class="history-header">
                        <div class="history-date">
                            <span class="date">${inv.date}</span>
                            <span class="time">${inv.time}</span>
                        </div>
                        <div class="history-invoice-num">${inv.invoice_number}</div>
                    </div>
                    <div class="history-visitor">
                        <span class="visitor-badge" style="background: ${inv.visitor.color}20; color: ${inv.visitor.color}; border: 1px solid ${inv.visitor.color}">
                            ${inv.visitor.code || ''} ${inv.visitor.name}
                        </span>
                    </div>
                    <div class="history-items">${itemsHtml}</div>
                    <div class="history-total">
                        <span>${toPersian(inv.total_qty)} بسته</span>
                        <span class="amount">${formatPrice(inv.total_amount)}</span>
                    </div>
                </div>
            `;
        });
        
        listDiv.innerHTML = html;
        
    } catch (e) {
        listDiv.innerHTML = '<div class="empty-state">خطا در اتصال</div>';
        console.error(e);
    }
}

function toPersian(num) {
    if (!num && num !== 0) return '-';
    return num.toString().replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
}

function formatPrice(num) {
    if (!num) return '-';
    return toPersian(parseInt(num).toLocaleString('en-US')) + ' تومان';
}

function openAddModal() {
    document.getElementById('addModal').classList.add('active');
}

function openEditCustomerModal(customer) {
    document.getElementById('edit_customer_id').value = customer.id;
    document.getElementById('edit_name').value = customer.name;
    document.getElementById('edit_phone').value = customer.phone || '';
    document.getElementById('edit_address').value = customer.address || '';
    document.getElementById('edit_city_id').value = customer.city_id || '';
    filterRegionsForForm(customer.city_id || '', 'edit_region_id');
    setTimeout(() => {
        document.getElementById('edit_region_id').value = customer.region_id || '';
    }, 100);
    document.getElementById('edit_description').value = customer.description || '';
    document.getElementById('editModal').classList.add('active');
}

function openImportModal() {
    document.getElementById('importModal').classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

function confirmDeleteCustomer(id, name) {
    if (confirm('آیا از حذف "' + name + '" اطمینان دارید؟')) {
        document.getElementById('delete_customer_id').value = id;
        document.getElementById('deleteForm').submit();
    }
}

function updateRegions(cityId) {
    const select = document.getElementById('regionSelect');
    const options = select.querySelectorAll('option[data-city]');
    options.forEach(opt => {
        opt.style.display = (!cityId || opt.dataset.city == cityId) ? '' : 'none';
    });
    if (cityId) select.value = '';
}

function filterRegionsForForm(cityId, selectId) {
    const select = document.getElementById(selectId);
    const options = select.querySelectorAll('option[data-city]');
    options.forEach(opt => {
        opt.style.display = (!cityId || opt.dataset.city == cityId) ? '' : 'none';
    });
    select.value = '';
}

function switchTab(btn, format) {
    document.querySelectorAll('.tabs .tab').forEach(t => t.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('importFormat').value = format;
    
    const textarea = document.getElementById('importData');
    if (format === 'json') {
        textarea.placeholder = '[{"name":"فروشگاه احمدی","phone":"09123456789","address":"خیابان اصلی","city":"بندرلنگه","region":"مرکز"}]';
    } else {
        textarea.placeholder = 'نام,شماره,آدرس,شهر,منطقه,توضیح\nفروشگاه احمدی,09123456789,خیابان اصلی,بندرلنگه,مرکز,';
    }
}

// Close modal on outside click
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal(modal.id);
    });
});

// Init region filter
updateRegions(<?= $filterCity ?>);
</script>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.header-actions {
    display: flex;
    gap: 0.5rem;
}

.color-stats {
    display: flex;
    gap: 1rem;
    margin-bottom: 1rem;
    flex-wrap: wrap;
}

.color-stat {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 1rem;
    background: var(--bg-card);
    border-radius: 8px;
    font-size: 0.875rem;
}

.color-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.color-stat.white .color-dot { background: #e5e7eb; border: 1px solid #9ca3af; }
.color-stat.green .color-dot { background: #22c55e; }
.color-stat.yellow .color-dot { background: #eab308; }
.color-stat.orange .color-dot { background: #f97316; }
.color-stat.red .color-dot { background: #ef4444; }
.color-stat.purple .color-dot { background: #a855f7; }

.filter-card {
    padding: 1rem;
    margin-bottom: 1.5rem;
}

.filter-form {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    align-items: end;
}

.filter-form .form-group {
    margin: 0;
    min-width: 150px;
}

.filter-form .search-group {
    flex: 1;
    min-width: 200px;
}

.customers-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 1rem;
}

.customer-card {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 1rem;
    border-right: 4px solid #e5e7eb;
    transition: all 0.2s;
}

.customer-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.customer-card.status-white { border-right-color: #e5e7eb; }
.customer-card.status-green { border-right-color: #22c55e; }
.customer-card.status-yellow { border-right-color: #eab308; }
.customer-card.status-orange { border-right-color: #f97316; }
.customer-card.status-red { border-right-color: #ef4444; }
.customer-card.status-purple { border-right-color: #a855f7; }

.customer-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 0.75rem;
}

.customer-header h4 {
    margin: 0;
    font-size: 1rem;
}

.customer-actions {
    display: flex;
    gap: 0.25rem;
}

.btn-icon {
    background: transparent;
    border: none;
    padding: 0.25rem;
    cursor: pointer;
    color: var(--text-secondary);
    border-radius: 4px;
    transition: all 0.2s;
}

.btn-icon:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
}

.btn-icon.danger:hover {
    color: var(--danger);
}

.customer-info {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.info-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.info-row.routes {
    color: var(--primary);
}

.customer-footer {
    margin-top: 0.75rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--border);
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
}

.tabs {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1rem;
}

.tab {
    padding: 0.5rem 1rem;
    background: var(--bg-hover);
    border: none;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}

.tab.active {
    background: var(--primary);
    color: white;
}

.import-help {
    background: var(--bg-hover);
    padding: 1rem;
    border-radius: 8px;
    font-size: 0.875rem;
}

.import-help pre {
    background: var(--bg-card);
    padding: 0.5rem;
    border-radius: 4px;
    margin: 0.5rem 0;
    overflow-x: auto;
    font-size: 0.75rem;
}

.empty-state {
    text-align: center;
    padding: 3rem;
    color: var(--text-secondary);
}

.empty-state svg {
    margin-bottom: 1rem;
    opacity: 0.5;
}

@media (max-width: 768px) {
    .filter-form {
        flex-direction: column;
    }
    
    .filter-form .form-group,
    .filter-form .search-group {
        width: 100%;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .customers-grid {
        grid-template-columns: 1fr;
    }
}

/* History Modal Styles */
.btn-icon.info {
    color: var(--info);
}

.btn-icon.info:hover {
    background: rgba(6, 182, 212, 0.1);
}

.modal-lg {
    max-width: 700px;
}

.history-stats {
    display: flex;
    gap: 1rem;
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
}

.stat-item {
    flex: 1;
    min-width: 100px;
    text-align: center;
    padding: 1rem;
    background: var(--bg-tertiary);
    border-radius: var(--radius);
}

.stat-item.success {
    background: rgba(34, 201, 151, 0.1);
}

.stat-value {
    display: block;
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text-primary);
}

.stat-label {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.history-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.history-item {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 1rem;
    background: var(--bg-tertiary);
    border-radius: var(--radius);
    font-size: 0.9rem;
}

.history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.history-date {
    display: flex;
    gap: 0.5rem;
    align-items: center;
}

.history-date .date {
    font-weight: 600;
}

.history-date .time {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.history-invoice-num {
    font-size: 0.8rem;
    color: var(--primary);
    font-weight: 600;
}

.visitor-badge {
    display: inline-block;
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.history-items {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.item-tag {
    display: inline-block;
    padding: 0.2rem 0.5rem;
    background: var(--bg-secondary);
    border-radius: var(--radius-sm);
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.history-total {
    display: flex;
    justify-content: space-between;
    padding-top: 0.5rem;
    border-top: 1px dashed var(--border-color);
    font-size: 0.9rem;
}

.history-total .amount {
    font-weight: 600;
    color: var(--success);
}

.loading-spinner {
    text-align: center;
    padding: 2rem;
    color: var(--text-muted);
}

@media (max-width: 600px) {
    .history-stats {
        flex-direction: column;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
