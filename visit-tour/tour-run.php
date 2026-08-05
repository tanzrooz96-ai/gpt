<?php
require __DIR__ . '/config.php';
require_login();
close_stale_sessions();

$me = current_user();
$tourId = (int)($_GET['tour'] ?? $_POST['tour'] ?? 0);

$st = db()->prepare('SELECT * FROM tours WHERE id = ?');
$st->execute([$tourId]);
$tour = $st->fetch();
if (!$tour) {
    flash_set('error', 'تور یافت نشد.');
    redirect('tours.php');
}

/* جلسه فعال این تور */
function active_session(int $tourId): ?array {
    $st = db()->prepare('SELECT s.*, u.name AS user_name FROM tour_sessions s JOIN users u ON u.id = s.user_id WHERE s.tour_id = ? AND s.ended_at IS NULL ORDER BY s.id DESC LIMIT 1');
    $st->execute([$tourId]);
    return $st->fetch() ?: null;
}

$session = active_session($tourId);

/* ---------- عملیات ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    /* شروع تور */
    if ($action === 'start') {
        if ($session && (int)$session['user_id'] !== (int)$me['id']) {
            flash_set('error', 'این تور هم‌اکنون توسط «' . $session['user_name'] . '» در حال انجام است.');
            redirect('tours.php');
        }
        if (!$session) {
            db()->prepare('INSERT INTO tour_sessions (tour_id, user_id, started_at) VALUES (?,?,?)')
                ->execute([$tourId, $me['id'], now()]);
            log_activity('tour_start', 'شروع تور: ' . $tour['name']);
        }
        redirect('tour-run.php?tour=' . $tourId);
    }

    /* پایان تور */
    if ($action === 'end') {
        if ($session && ((int)$session['user_id'] === (int)$me['id'] || is_admin())) {
            db()->prepare('UPDATE tour_sessions SET ended_at = ? WHERE id = ?')->execute([now(), $session['id']]);
            $stat = db()->prepare('SELECT COUNT(*) v, COALESCE(SUM(bought),0) b FROM visits WHERE session_id = ?');
            $stat->execute([$session['id']]);
            $s = $stat->fetch();
            log_activity('tour_end', 'پایان تور «' . $tour['name'] . '» — ' . $s['v'] . ' ویزیت، ' . $s['b'] . ' خرید');
            flash_set('ok', 'تور به پایان رسید. ' . $s['v'] . ' ویزیت ثبت شد (' . $s['b'] . ' خرید).');
        }
        redirect('tour-history.php?id=' . $tourId);
    }

    /* ثبت ویزیت (AJAX) */
    if ($action === 'visit') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$session || (int)$session['user_id'] !== (int)$me['id']) {
            echo json_encode(['ok' => false, 'msg' => 'جلسه فعالی برای شما وجود ندارد.']);
            exit;
        }
        $cid = (int)($_POST['customer_id'] ?? 0);
        $chk = db()->prepare('SELECT 1 FROM tour_customers WHERE tour_id = ? AND customer_id = ?');
        $chk->execute([$tourId, $cid]);
        if (!$chk->fetchColumn()) {
            echo json_encode(['ok' => false, 'msg' => 'مشتری در این تور نیست.']);
            exit;
        }

        $visitType = $_POST['visit_type'] ?? '';
        $bought = (int)($_POST['bought'] ?? -1);
        $packages = (int)($_POST['packages'] ?? 0);
        $reason = trim($_POST['no_buy_reason'] ?? '');
        $note = trim($_POST['note'] ?? '');

        if (!in_array($visitType, ['حضوری', 'تلفنی'], true)) {
            echo json_encode(['ok' => false, 'msg' => 'نوع ویزیت را انتخاب کنید.']);
            exit;
        }
        if ($bought !== 0 && $bought !== 1) {
            echo json_encode(['ok' => false, 'msg' => 'نتیجه ویزیت را مشخص کنید.']);
            exit;
        }
        if ($bought === 1 && $packages < 1) {
            echo json_encode(['ok' => false, 'msg' => 'تعداد بسته را وارد کنید.']);
            exit;
        }
        if ($bought === 0 && $reason === '') {
            echo json_encode(['ok' => false, 'msg' => 'دلیل نخریدن را انتخاب کنید.']);
            exit;
        }

        db()->prepare('INSERT INTO visits (session_id, tour_id, customer_id, user_id, visit_type, bought, packages, no_buy_reason, note, created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
                visit_type = VALUES(visit_type),
                bought = VALUES(bought),
                packages = VALUES(packages),
                no_buy_reason = VALUES(no_buy_reason),
                note = VALUES(note),
                created_at = VALUES(created_at)')
            ->execute([
                $session['id'], $tourId, $cid, $me['id'], $visitType, $bought,
                $bought === 1 ? $packages : null,
                $bought === 0 ? $reason : null,
                $note ?: null, now(),
            ]);

        $cn = db()->prepare('SELECT name FROM customers WHERE id = ?');
        $cn->execute([$cid]);
        $cname = $cn->fetchColumn();
        log_activity('visit', 'ویزیت ' . $visitType . ' «' . $cname . '» — ' . ($bought ? "خرید ($packages بسته)" : "نخرید ($reason)"));

        $stat = db()->prepare('SELECT COUNT(*) v, COALESCE(SUM(bought),0) b, COALESCE(SUM(packages),0) p FROM visits WHERE session_id = ?');
        $stat->execute([$session['id']]);
        $s = $stat->fetch();
        echo json_encode(['ok' => true, 'stats' => ['v' => (int)$s['v'], 'b' => (int)$s['b'], 'p' => (int)$s['p']]]);
        exit;
    }
}

/* ---------- نمایش ---------- */
if (!$session) {
    flash_set('error', 'برای این تور جلسه فعالی وجود ندارد. ابتدا «شروع تور» را بزنید.');
    redirect('tours.php');
}
if ((int)$session['user_id'] !== (int)$me['id'] && !is_admin()) {
    flash_set('error', 'این تور هم‌اکنون توسط «' . $session['user_name'] . '» در حال انجام است.');
    redirect('tours.php');
}

$st = db()->prepare('SELECT c.* FROM tour_customers tc JOIN customers c ON c.id = tc.customer_id WHERE tc.tour_id = ? ORDER BY c.name');
$st->execute([$tourId]);
$customers = $st->fetchAll();

$visited = [];
$st = db()->prepare('SELECT * FROM visits WHERE session_id = ?');
$st->execute([$session['id']]);
foreach ($st as $v) {
    $visited[$v['customer_id']] = $v;
}

/* آخرین نتیجه هر مشتری در اجراهای قبلی همین تور */
$prev = [];
$st = db()->prepare('SELECT v.customer_id, v.bought, v.no_buy_reason, v.packages, v.created_at
    FROM visits v
    JOIN (SELECT customer_id, MAX(id) mid FROM visits WHERE tour_id = ? AND session_id <> ? GROUP BY customer_id) m
      ON m.mid = v.id');
$st->execute([$tourId, $session['id']]);
foreach ($st as $p) {
    $prev[$p['customer_id']] = $p;
}

$total = count($customers);
$done = count($visited);
$boughtCount = 0;
$pkgSum = 0;
foreach ($visited as $v) {
    if ((int)$v['bought'] === 1) {
        $boughtCount++;
        $pkgSum += (int)$v['packages'];
    }
}

page_head('اجرای تور: ' . $tour['name'], 'tours');
?>

<div class="page-title">
    <h1>▶️ <?= esc($tour['name']) ?></h1>
    <form method="post" class="inline" onsubmit="return confirm('تور به پایان برسد؟')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="end">
        <input type="hidden" name="tour" value="<?= $tourId ?>">
        <button type="submit" class="btn btn-danger">⏹ پایان تور</button>
    </form>
</div>

<div class="card run-stats">
    <div class="stat-tile"><div class="stat-num" id="st-done"><?= $done ?></div><div class="stat-lbl">از <?= $total ?> ویزیت</div></div>
    <div class="stat-tile ok"><div class="stat-num" id="st-bought"><?= $boughtCount ?></div><div class="stat-lbl">خرید</div></div>
    <div class="stat-tile bad"><div class="stat-num" id="st-nobuy"><?= $done - $boughtCount ?></div><div class="stat-lbl">نخرید</div></div>
    <div class="stat-tile"><div class="stat-num" id="st-pkg"><?= $pkgSum ?></div><div class="stat-lbl">بسته</div></div>
</div>

<div class="progress">
    <div class="progress-fill" id="progress-fill" data-total="<?= $total ?>"
         style="width: <?= $total > 0 ? round(100 * $done / $total) : 0 ?>%"></div>
</div>

<div class="filter-bar">
    <input type="text" id="cust-filter" placeholder="🔍 جستجوی سریع بین مشتریان این تور..." oninput="filterCustomers()">
    <div class="filter-chips">
        <button type="button" class="fchip active" onclick="setFilter('all', this)">همه</button>
        <button type="button" class="fchip" onclick="setFilter('pending', this)">⏳ ویزیت‌نشده</button>
        <button type="button" class="fchip" onclick="setFilter('bought', this)">✅ خرید</button>
        <button type="button" class="fchip" onclick="setFilter('nobuy', this)">❌ نخرید</button>
        <button type="button" class="fchip" onclick="sortByDistance(this)">📍 نزدیک‌ترین</button>
    </div>
</div>

<p class="filter-empty" id="filter-empty" style="display:none">مشتری‌ای با این فیلتر پیدا نشد.</p>

<div class="list" id="customer-list">
<?php foreach ($customers as $c):
    $v = $visited[$c['id']] ?? null;
    $status = $v ? ((int)$v['bought'] === 1 ? 'bought' : 'nobuy') : 'pending';
    $p = $prev[$c['id']] ?? null;
    $prevText = '';
    if ($p) {
        $prevText = (int)$p['bought'] === 1
            ? '↩️ دفعه قبل: خرید کرد (' . (int)$p['packages'] . ' بسته) — ' . jdate($p['created_at'], false)
            : '↩️ دفعه قبل: نخرید (' . $p['no_buy_reason'] . ') — ' . jdate($p['created_at'], false);
    }
?>
    <div class="list-item cust-card <?= $status ?>" id="cust-<?= (int)$c['id'] ?>"
         data-id="<?= (int)$c['id'] ?>"
         data-name="<?= esc($c['name']) ?>"
         data-phone="<?= esc($c['phone'] ?? '') ?>"
         data-address="<?= esc($c['address'] ?? '') ?>"
         data-lat="<?= esc($c['lat'] ?? '') ?>"
         data-lng="<?= esc($c['lng'] ?? '') ?>"
         data-prev="<?= esc($prevText) ?>"
         data-visit='<?= $v ? esc(json_encode([
             'visit_type' => $v['visit_type'],
             'bought' => (int)$v['bought'],
             'packages' => (int)($v['packages'] ?? 0),
             'no_buy_reason' => $v['no_buy_reason'] ?? '',
             'note' => $v['note'] ?? '',
         ], JSON_UNESCAPED_UNICODE)) : '' ?>'
         onclick="openVisitModal(this)">
        <div class="list-main">
            <strong><?= esc($c['name']) ?></strong>
            <div class="meta">
                <?php if ($c['phone']): ?><span class="chip">📞 <?= esc($c['phone']) ?></span><?php endif; ?>
                <?php if ($c['address']): ?><span class="chip">🏠 <?= esc($c['address']) ?></span><?php endif; ?>
            </div>
            <?php if ($prevText): ?>
                <div class="prev-hint <?= (int)$p['bought'] === 1 ? 'ok-text' : 'bad-text' ?>"><?= esc($prevText) ?></div>
            <?php endif; ?>
        </div>
        <div class="cust-status">
            <?php if ($status === 'bought'): ?>✅<?php elseif ($status === 'nobuy'): ?>❌<?php else: ?>⏳<?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<!-- مودال ویزیت -->
<div class="modal-back" id="visit-modal" style="display:none" onclick="if(event.target===this)closeVisitModal()">
    <div class="modal">
        <div class="modal-head">
            <h3 id="vm-name">—</h3>
            <button class="modal-close" onclick="closeVisitModal()">✕</button>
        </div>

        <div class="vm-contact" id="vm-contact"></div>
        <div class="vm-prev" id="vm-prev" style="display:none"></div>

        <form id="visit-form" onsubmit="return submitVisit(event)">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="visit">
            <input type="hidden" name="tour" value="<?= $tourId ?>">
            <input type="hidden" name="customer_id" id="vm-cid" value="">

            <label>نوع ویزیت</label>
            <div class="seg" id="seg-type">
                <label class="seg-item"><input type="radio" name="visit_type" value="حضوری"><span>🚶 حضوری</span></label>
                <label class="seg-item"><input type="radio" name="visit_type" value="تلفنی"><span>📞 تلفنی</span></label>
            </div>

            <label>نتیجه ویزیت</label>
            <div class="seg" id="seg-result">
                <label class="seg-item seg-ok"><input type="radio" name="bought" value="1" onchange="toggleResult()"><span>✅ خرید کرد</span></label>
                <label class="seg-item seg-bad"><input type="radio" name="bought" value="0" onchange="toggleResult()"><span>❌ نخرید</span></label>
            </div>

            <div id="box-bought" style="display:none">
                <label>چند بسته خرید؟</label>
                <div class="qty-row">
                    <button type="button" class="btn btn-light qty-btn" onclick="stepQty(-1)">−</button>
                    <input type="number" name="packages" id="vm-packages" min="1" inputmode="numeric" placeholder="تعداد بسته">
                    <button type="button" class="btn btn-light qty-btn" onclick="stepQty(1)">+</button>
                </div>
            </div>

            <div id="box-nobuy" style="display:none">
                <label>دلیل نخریدن</label>
                <select name="no_buy_reason" id="vm-reason">
                    <option value="">— انتخاب کنید —</option>
                    <option>بار داشت</option>
                    <option>مغازه بسته بود</option>
                    <option>جواب نداد</option>
                    <option>مشکل مالی داشت</option>
                    <option>از رقیب خرید کرده</option>
                    <option>قیمت را نپسندید</option>
                    <option>سایر</option>
                </select>
            </div>

            <label>یادداشت <span class="muted">(اختیاری)</span></label>
            <input type="text" name="note" id="vm-note" placeholder="توضیحات بیشتر...">

            <div class="modal-err" id="vm-err" style="display:none"></div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-block">💾 ثبت ویزیت</button>
            </div>
        </form>
    </div>
</div>

<?php page_foot('tours'); ?>
