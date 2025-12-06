<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();

$invoiceId = (int)($_GET['id'] ?? 0);
$success = isset($_GET['success']);

// Get invoice
$stmt = $pdo->prepare("SELECT i.*, 
    u.full_name as user_name, u.visitor_code,
    c.name as customer_name, c.phone as customer_phone, c.address as customer_address
    FROM invoices i
    JOIN users u ON i.user_id = u.id
    JOIN customers c ON i.customer_id = c.id
    WHERE i.id = ?");
$stmt->execute([$invoiceId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    header('Location: invoices.php');
    exit;
}

// Get items
$stmt = $pdo->prepare("SELECT ii.*, p.name as product_name, p.code as product_code, p.unit
    FROM invoice_items ii
    JOIN products p ON ii.product_id = p.id
    WHERE ii.invoice_id = ?");
$stmt->execute([$invoiceId]);
$items = $stmt->fetchAll();

$pageTitle = 'فاکتور ' . $invoice['invoice_number'];
$currentPage = 'invoices';
require_once 'includes/header.php';
?>

<?php if ($success): ?>
<div class="alert alert-success">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="m9 11 3 3L22 4"/>
        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
    </svg>
    فاکتور با موفقیت ثبت شد! امتیاز: <?= toPersianNum($invoice['total_points']) ?>
</div>
<?php endif; ?>

<div class="page-header no-print">
    <h1>فاکتور <?= $invoice['invoice_number'] ?></h1>
    <div class="header-actions">
        <button class="btn btn-success" onclick="sendToWhatsApp()" style="background: #25D366;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
            واتساپ
        </button>
        <button class="btn btn-secondary" onclick="window.print()">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="6 9 6 2 18 2 18 9"/>
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                <rect x="6" y="14" width="12" height="8"/>
            </svg>
            چاپ
        </button>
        <a href="invoices.php" class="btn btn-secondary">بازگشت</a>
    </div>
</div>

<div class="invoice-container">
    <div class="invoice-paper">
        <!-- Header -->
        <div class="invoice-header">
            <div class="company-info">
                <h1>پخش برادران ۳</h1>
                <p>توزیع مواد غذایی و نوشیدنی</p>
                <p>بندرلنگه - استان هرمزگان</p>
            </div>
            <div class="invoice-meta">
                <div class="invoice-number"><?= $invoice['invoice_number'] ?></div>
                <div class="invoice-date"><?= toPersianNum(jdate('Y/m/d H:i', strtotime($invoice['created_at']))) ?></div>
            </div>
        </div>
        
        <!-- Customer & Seller Info -->
        <div class="invoice-parties">
            <div class="party-box">
                <h4>مشتری</h4>
                <p class="name"><?= htmlspecialchars($invoice['customer_name']) ?></p>
                <?php if ($invoice['customer_phone']): ?>
                <p><?= htmlspecialchars($invoice['customer_phone']) ?></p>
                <?php endif; ?>
                <?php if ($invoice['customer_address']): ?>
                <p><?= htmlspecialchars($invoice['customer_address']) ?></p>
                <?php endif; ?>
            </div>
            <div class="party-box">
                <h4>فروشنده</h4>
                <p class="name"><?= htmlspecialchars($invoice['user_name']) ?></p>
            </div>
        </div>
        
        <!-- Items Table -->
        <table class="invoice-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>کالا</th>
                    <th>کد</th>
                    <th>واحد</th>
                    <th>تعداد</th>
                    <th>قیمت واحد</th>
                    <th>جمع</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i => $item): ?>
                <tr>
                    <td><?= toPersianNum($i + 1) ?></td>
                    <td><?= htmlspecialchars($item['product_name']) ?></td>
                    <td><?= htmlspecialchars($item['product_code'] ?: '-') ?></td>
                    <td><?= htmlspecialchars($item['unit']) ?></td>
                    <td><?= toPersianNum($item['quantity']) ?></td>
                    <td><?= toPersianNum(formatNumber($item['unit_price'])) ?></td>
                    <td><?= toPersianNum(formatNumber($item['quantity'] * $item['unit_price'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" class="total-label">جمع کل:</td>
                    <td class="total-value"><?= toPersianNum(formatNumber($invoice['total_amount'])) ?> تومان</td>
                </tr>
            </tfoot>
        </table>
        
        <?php if ($invoice['notes']): ?>
        <div class="invoice-notes">
            <h4>یادداشت:</h4>
            <p><?= nl2br(htmlspecialchars($invoice['notes'])) ?></p>
        </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="invoice-footer">
            <div class="signature-box">
                <div class="signature-line"></div>
                <p>امضای فروشنده</p>
            </div>
            <div class="signature-box">
                <div class="signature-line"></div>
                <p>امضای مشتری</p>
            </div>
        </div>
        
        <div class="invoice-points no-print">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
            <span>امتیاز این فاکتور: <?= toPersianNum($invoice['total_points']) ?></span>
        </div>
    </div>
</div>

<style>
.invoice-container {
    max-width: 800px;
    margin: 0 auto;
}

.invoice-paper {
    background: white;
    padding: 2rem;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.invoice-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    padding-bottom: 1.5rem;
    border-bottom: 2px solid var(--primary);
    margin-bottom: 1.5rem;
}

.company-info h1 {
    margin: 0;
    color: var(--primary);
    font-size: 1.5rem;
}

.company-info p {
    margin: 0.25rem 0 0;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.invoice-meta {
    text-align: left;
}

.invoice-number {
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--primary);
    font-family: monospace;
}

.invoice-date {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.invoice-parties {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}

.party-box {
    padding: 1rem;
    background: var(--bg-secondary);
    border-radius: 8px;
}

.party-box h4 {
    margin: 0 0 0.5rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.party-box .name {
    font-weight: 600;
    font-size: 1.125rem;
    margin: 0 0 0.25rem;
}

.party-box p {
    margin: 0;
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.invoice-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 1.5rem;
}

.invoice-table th,
.invoice-table td {
    padding: 0.75rem;
    text-align: right;
    border: 1px solid var(--border-color);
}

.invoice-table th {
    background: var(--bg-secondary);
    font-weight: 600;
}

.invoice-table tbody tr:nth-child(even) {
    background: rgba(0,0,0,0.02);
}

.invoice-table tfoot td {
    background: var(--primary-light);
    font-weight: 600;
}

.total-label {
    text-align: left;
}

.total-value {
    font-size: 1.125rem;
    color: var(--primary);
}

.invoice-notes {
    padding: 1rem;
    background: #fef3c7;
    border-radius: 8px;
    margin-bottom: 1.5rem;
}

.invoice-notes h4 {
    margin: 0 0 0.5rem;
    font-size: 0.875rem;
}

.invoice-notes p {
    margin: 0;
}

.invoice-footer {
    display: flex;
    justify-content: space-between;
    margin-top: 2rem;
    padding-top: 1rem;
}

.signature-box {
    text-align: center;
    width: 200px;
}

.signature-line {
    height: 1px;
    background: var(--text-secondary);
    margin-bottom: 0.5rem;
}

.signature-box p {
    margin: 0;
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.invoice-points {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    margin-top: 1.5rem;
    padding: 1rem;
    background: linear-gradient(135deg, var(--primary-light), #dbeafe);
    border-radius: 8px;
    color: var(--primary);
    font-weight: 600;
}

.header-actions {
    display: flex;
    gap: 0.5rem;
}

@media print {
    .no-print {
        display: none !important;
    }
    
    .sidebar, .header, .page-header {
        display: none !important;
    }
    
    .main-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    
    .invoice-paper {
        box-shadow: none;
        padding: 0;
    }
    
    body {
        background: white;
    }
}
</style>

<script>
function sendToWhatsApp() {
    const invoiceData = {
        number: '<?= $invoice['invoice_number'] ?>',
        customer: '<?= htmlspecialchars($invoice['customer_name'], ENT_QUOTES) ?>',
        phone: '<?= htmlspecialchars($invoice['customer_phone'] ?? '', ENT_QUOTES) ?>',
        address: '<?= htmlspecialchars($invoice['customer_address'] ?? '', ENT_QUOTES) ?>',
        visitor: '<?= htmlspecialchars($invoice['user_name'], ENT_QUOTES) ?>',
        visitorCode: '<?= htmlspecialchars($invoice['visitor_code'] ?? '', ENT_QUOTES) ?>',
        items: `<?php 
            $itemsText = '';
            foreach ($items as $i => $item) {
                $itemsText .= ($i + 1) . '. ' . $item['product_name'] . ' x ' . $item['quantity'] . "\n";
            }
            echo addslashes(trim($itemsText));
        ?>`,
        total: <?= array_sum(array_column($items, 'quantity')) ?>
    };
    
    const visitorInfo = invoiceData.visitorCode 
        ? `${invoiceData.visitor} (${invoiceData.visitorCode})`
        : invoiceData.visitor;
    
    const text = `*سفارش*
--------------------------------
شماره: ${invoiceData.number}
مشتری: ${invoiceData.customer}
تلفن: ${invoiceData.phone || '-'}
آدرس: ${invoiceData.address || '-'}
--------------------------------
کالاها:
${invoiceData.items}
--------------------------------
مجموع: ${invoiceData.total} بسته
ویزیتور: ${visitorInfo}
--------------------------------
پخش برادران 3`;
    
    const encoded = encodeURIComponent(text);
    window.open(`https://wa.me/?text=${encoded}`, '_blank');
}
</script>

<?php require_once 'includes/footer.php'; ?>
