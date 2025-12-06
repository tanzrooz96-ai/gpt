<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();

// فقط ویزیتورها می‌توانند فاکتور ثبت کنند
if ($user['role'] !== 'visitor') {
    header('Location: dashboard.php');
    exit;
}

$pageTitle = 'ثبت سفارش';

// Get customer from URL
$customerId = (int)($_GET['customer_id'] ?? 0);
$visitId = (int)($_GET['visit_id'] ?? 0);

$customer = null;
if ($customerId) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch();
}

// Get products
$products = $pdo->query("SELECT * FROM products WHERE is_active = 1 ORDER BY category, name")->fetchAll();

// Get categories
$categories = $pdo->query("SELECT DISTINCT category FROM products WHERE is_active = 1 AND category IS NOT NULL AND category != '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#3b82f6">
    <title><?= $pageTitle ?> | پخش برادران ۳</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --header-h: 55px;
        }
        
        body {
            background: var(--bg-primary);
        }
        
        /* Header */
        .pos-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: var(--header-h);
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 var(--sp-3);
            z-index: 100;
        }
        
        .pos-header-title {
            font-size: var(--font-md);
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: var(--sp-2);
        }
        
        .header-btn {
            width: var(--sp-5);
            height: var(--sp-5);
            border: none;
            background: var(--bg-tertiary);
            border-radius: var(--radius-sm);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-primary);
            transition: var(--transition);
        }
        
        .header-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .back-link {
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-primary);
            padding: var(--sp-1);
            border-radius: var(--radius-sm);
            transition: var(--transition);
        }
        
        .back-link:hover {
            background: var(--bg-tertiary);
        }
        
        /* iOS-style Theme Switch */
        .theme-switch {
            position: relative;
            width: 56px;
            height: 28px;
            display: block;
            cursor: pointer;
        }
        
        .theme-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .theme-slider {
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            border-radius: 28px;
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .theme-slider::before {
            content: '';
            position: absolute;
            width: 22px;
            height: 22px;
            left: 3px;
            top: 3px;
            background: white;
            border-radius: 50%;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .theme-icon {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            transition: opacity 0.3s;
        }
        
        .theme-icon.sun {
            right: 6px;
            opacity: 1;
        }
        
        .theme-icon.moon {
            left: 6px;
            opacity: 0;
        }
        
        .theme-switch input:checked + .theme-slider {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
        }
        
        .theme-switch input:checked + .theme-slider::before {
            transform: translateX(28px);
        }
        
        .theme-switch input:checked + .theme-slider .sun {
            opacity: 0;
        }
        
        .theme-switch input:checked + .theme-slider .moon {
            opacity: 1;
        }
        
        .header-actions {
            display: flex;
            gap: var(--sp-2);
        }
        
        /* Main */
        .pos-main {
            padding-top: calc(var(--header-h) + var(--sp-3));
            padding-bottom: 100px;
            min-height: 100vh;
        }
        
        .pos-content {
            padding: 0 var(--sp-3);
            max-width: 800px;
            margin: 0 auto;
        }
        
        /* Start Screen */
        .start-screen {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: calc(100vh - 200px);
            text-align: center;
            padding: var(--sp-4);
        }
        
        .start-icon {
            width: var(--sp-7);
            height: var(--sp-7);
            background: linear-gradient(135deg, var(--primary), var(--purple));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: var(--sp-4);
            box-shadow: 0 8px var(--sp-5) rgba(59, 130, 246, 0.3);
        }
        
        .start-icon svg {
            width: 40px;
            height: 40px;
            stroke: white;
        }
        
        .start-title {
            font-size: var(--font-xl);
            font-weight: 700;
            margin-bottom: var(--sp-2);
        }
        
        .start-desc {
            color: var(--text-secondary);
            font-size: var(--font-sm);
            margin-bottom: var(--sp-5);
        }
        
        .start-btn {
            padding: var(--sp-4) var(--sp-5);
            font-size: var(--font-md);
            border-radius: var(--radius-full);
        }
        
        /* Products Screen */
        .products-screen {
            display: none;
        }
        
        .products-screen.active {
            display: block;
        }
        
        /* Search */
        .search-bar {
            display: flex;
            gap: var(--sp-2);
            margin-bottom: var(--sp-3);
        }
        
        .search-bar input {
            flex: 1;
            padding: var(--sp-3);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            font-size: var(--font-base);
            background: var(--bg-secondary);
            color: var(--text-primary);
        }
        
        .search-bar input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        /* Categories */
        .category-scroll {
            display: flex;
            gap: var(--sp-2);
            overflow-x: auto;
            padding-bottom: var(--sp-2);
            margin-bottom: var(--sp-3);
            -webkit-overflow-scrolling: touch;
        }
        
        .category-scroll::-webkit-scrollbar {
            display: none;
        }
        
        .category-btn {
            flex-shrink: 0;
            padding: var(--sp-2) var(--sp-3);
            border: 2px solid var(--border-color);
            background: var(--bg-secondary);
            border-radius: var(--radius-full);
            font-size: var(--font-sm);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            color: var(--text-secondary);
        }
        
        .category-btn.active {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }
        
        /* Products Grid */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: var(--sp-3);
        }
        
        .product-card {
            background: var(--bg-card);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            padding: var(--sp-3);
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            position: relative;
        }
        
        .product-card:active {
            transform: scale(0.97);
        }
        
        .product-card.selected {
            border-color: var(--success);
            background: rgba(16, 185, 129, 0.08);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }
        
        .product-card.out-of-stock {
            opacity: 0.5;
            pointer-events: none;
        }
        
        .product-card.out-of-stock::after {
            content: 'ناموجود';
            position: absolute;
            top: var(--sp-2);
            left: var(--sp-2);
            background: var(--warning);
            color: white;
            font-size: var(--font-xs);
            padding: 2px var(--sp-2);
            border-radius: var(--radius-sm);
            font-weight: 700;
        }
        
        /* بج تعداد - بزرگتر */
        .qty-badge {
            position: absolute;
            top: -12px;
            right: -12px;
            min-width: 32px;
            height: 32px;
            background: linear-gradient(135deg, var(--success), var(--success-dark));
            color: white;
            border-radius: var(--radius-full);
            font-size: var(--font-md);
            font-weight: 800;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 13px rgba(16, 185, 129, 0.4);
            padding: 0 var(--sp-2);
        }
        
        .product-card.selected .qty-badge {
            display: flex;
        }
        
        /* بج حذف - بزرگتر */
        .remove-badge {
            position: absolute;
            top: -12px;
            left: -12px;
            width: 32px;
            height: 32px;
            background: linear-gradient(135deg, var(--danger), #dc2626);
            color: white;
            border: none;
            border-radius: var(--radius-full);
            font-size: 20px;
            font-weight: 700;
            display: none;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 13px rgba(239, 68, 68, 0.4);
            line-height: 1;
        }
        
        .product-card.selected .remove-badge {
            display: flex;
        }
        
        .product-icon {
            font-size: var(--font-2xl);
            margin-bottom: var(--sp-2);
        }
        
        .product-name {
            font-size: var(--font-sm);
            font-weight: 600;
            margin-bottom: var(--sp-1);
            line-height: 1.3;
            max-height: 2.6em;
            overflow: hidden;
        }
        
        .product-price {
            font-size: var(--font-sm);
            color: var(--primary);
            font-weight: 700;
        }
        
        .product-stock {
            font-size: var(--font-xs);
            color: var(--text-muted);
            margin-top: var(--sp-1);
        }
        
        .product-stock.low {
            color: var(--danger);
        }
        
        /* Cart FAB */
        .cart-fab {
            display: none;
            position: fixed;
            bottom: var(--sp-4);
            left: var(--sp-4);
            height: var(--sp-6);
            background: linear-gradient(135deg, var(--primary), var(--purple));
            border: none;
            border-radius: var(--radius-full);
            color: white;
            font-size: var(--font-md);
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px var(--sp-4) rgba(59, 130, 246, 0.4);
            z-index: 90;
            align-items: center;
            justify-content: center;
            padding: 0 var(--sp-4);
            gap: var(--sp-2);
        }
        
        .cart-fab.show {
            display: flex;
        }
        
        .cart-fab svg {
            width: 24px;
            height: 24px;
        }
        
        /* Cart Modal */
        .cart-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            z-index: 200;
            align-items: flex-end;
        }
        
        .cart-modal.active {
            display: flex;
        }
        
        .cart-content {
            background: var(--bg-secondary);
            width: 100%;
            max-height: 90vh;
            border-radius: var(--radius-lg) var(--radius-lg) 0 0;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            animation: slideUp 0.3s ease;
        }
        
        @keyframes slideUp {
            from { transform: translateY(100%); }
        }
        
        .cart-header {
            padding: var(--sp-4);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .cart-header h3 {
            font-size: var(--font-lg);
            font-weight: 700;
        }
        
        .cart-close {
            width: var(--sp-5);
            height: var(--sp-5);
            border: none;
            background: var(--bg-tertiary);
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-size: var(--font-lg);
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .cart-close:hover {
            background: var(--danger);
            color: white;
        }
        
        .cart-body {
            flex: 1;
            overflow-y: auto;
            padding: var(--sp-3);
        }
        
        /* Customer Section */
        .customer-section {
            padding: var(--sp-3);
            background: var(--bg-tertiary);
            border-radius: var(--radius);
            margin-bottom: var(--sp-3);
        }
        
        .customer-section label {
            font-size: var(--font-sm);
            color: var(--text-secondary);
            margin-bottom: var(--sp-2);
            display: block;
        }
        
        .customer-search-wrapper {
            position: relative;
        }
        
        .customer-search-input {
            width: 100%;
            padding: var(--sp-3);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            font-size: var(--font-base);
            background: var(--bg-secondary);
            color: var(--text-primary);
        }
        
        .customer-search-input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .customer-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            max-height: 250px;
            overflow-y: auto;
            background: var(--bg-card);
            border: 2px solid var(--border-color);
            border-top: none;
            border-radius: 0 0 var(--radius) var(--radius);
            z-index: 100;
            display: none;
            box-shadow: var(--shadow-lg);
        }
        
        .customer-results.show {
            display: block;
        }
        
        .customer-result-item {
            padding: var(--sp-3);
            cursor: pointer;
            border-bottom: 1px solid var(--border-color);
            transition: background 0.15s;
        }
        
        .customer-result-item:last-child {
            border-bottom: none;
        }
        
        .customer-result-item:hover {
            background: var(--bg-tertiary);
        }
        
        .customer-result-name {
            font-weight: 600;
            font-size: var(--font-base);
        }
        
        .customer-result-phone {
            font-size: var(--font-sm);
            color: var(--text-secondary);
        }
        
        .customer-result-address {
            font-size: var(--font-xs);
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .customer-no-results {
            padding: var(--sp-3);
            text-align: center;
            color: var(--text-muted);
        }
        
        .customer-select {
            width: 100%;
            padding: var(--sp-3);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            font-size: var(--font-base);
            background: var(--bg-secondary);
            color: var(--text-primary);
        }
        
        .selected-customer {
            background: rgba(16, 185, 129, 0.1);
            border: 2px solid var(--success);
            border-radius: var(--radius);
            padding: var(--sp-3);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .selected-customer-name {
            font-weight: 700;
            font-size: var(--font-md);
        }
        
        .selected-customer-phone {
            font-size: var(--font-sm);
            color: var(--text-secondary);
        }
        
        .change-customer-btn {
            padding: var(--sp-2) var(--sp-3);
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            font-size: var(--font-sm);
            color: var(--text-secondary);
            cursor: pointer;
        }
        
        .change-customer-btn:hover {
            background: var(--bg-tertiary);
        }
        
        /* Cart Items */
        .cart-item {
            display: flex;
            align-items: center;
            gap: var(--sp-3);
            padding: var(--sp-3);
            background: var(--bg-card);
            border-radius: var(--radius);
            margin-bottom: var(--sp-2);
            box-shadow: var(--shadow);
        }
        
        .cart-item-info {
            flex: 1;
        }
        
        .cart-item-name {
            font-weight: 600;
            font-size: var(--font-base);
            margin-bottom: 2px;
        }
        
        .cart-item-price {
            font-size: var(--font-sm);
            color: var(--text-secondary);
        }
        
        .cart-item-controls {
            display: flex;
            align-items: center;
            gap: var(--sp-2);
        }
        
        .qty-btn {
            width: 32px;
            height: 32px;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-size: var(--font-lg);
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }
        
        .qty-btn.minus {
            background: rgba(239, 68, 68, 0.15);
            color: var(--danger);
        }
        
        .qty-btn.plus {
            background: rgba(16, 185, 129, 0.15);
            color: var(--success);
        }
        
        .qty-btn:active {
            transform: scale(0.9);
        }
        
        .cart-item-qty {
            font-weight: 800;
            font-size: var(--font-md);
            min-width: 36px;
            text-align: center;
            cursor: pointer;
            padding: var(--sp-1) var(--sp-2);
            background: var(--bg-tertiary);
            border-radius: var(--radius-sm);
            border: 1px dashed var(--border-color);
            transition: var(--transition);
        }
        
        .cart-item-qty:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .cart-item-total {
            font-weight: 700;
            color: var(--primary);
            font-size: var(--font-base);
            min-width: 80px;
            text-align: left;
        }
        
        /* Cart Footer */
        .cart-footer {
            padding: var(--sp-3);
            border-top: 1px solid var(--border-color);
            background: var(--bg-tertiary);
        }
        
        .cart-summary {
            margin-bottom: var(--sp-3);
        }
        
        .cart-summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: var(--sp-2);
            font-size: var(--font-sm);
        }
        
        .cart-summary-row.total {
            font-weight: 800;
            font-size: var(--font-lg);
            padding-top: var(--sp-2);
            border-top: 2px dashed var(--border-color);
            color: var(--success);
        }
        
        .submit-btn {
            width: 100%;
            padding: var(--sp-4);
            font-size: var(--font-md);
            border-radius: var(--radius);
        }
        
        /* Preview Modal */
        .preview-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            z-index: 300;
            align-items: center;
            justify-content: center;
            padding: var(--sp-4);
        }
        
        .preview-modal.active {
            display: flex;
        }
        
        .preview-content {
            background: white;
            width: 100%;
            max-width: 350px;
            border-radius: var(--radius);
            overflow: hidden;
        }
        
        .preview-receipt {
            padding: var(--sp-4);
            font-size: var(--font-sm);
            color: #000;
        }
        
        .preview-header {
            text-align: center;
            padding-bottom: var(--sp-3);
            border-bottom: 2px dashed #ccc;
            margin-bottom: var(--sp-3);
        }
        
        .preview-header h2 {
            font-size: var(--font-lg);
            margin-bottom: var(--sp-1);
        }
        
        .preview-header p {
            font-size: var(--font-xs);
            color: #666;
        }
        
        .preview-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: var(--sp-2);
            margin-bottom: var(--sp-3);
            padding-bottom: var(--sp-3);
            border-bottom: 1px dashed #ccc;
            font-size: var(--font-xs);
        }
        
        .preview-items {
            margin-bottom: var(--sp-3);
        }
        
        .preview-item {
            display: flex;
            justify-content: space-between;
            padding: var(--sp-1) 0;
            font-size: var(--font-xs);
        }
        
        .preview-item-name {
            flex: 1;
        }
        
        .preview-total {
            border-top: 2px dashed #ccc;
            padding-top: var(--sp-3);
            display: flex;
            justify-content: space-between;
            font-size: var(--font-md);
            font-weight: 700;
        }
        
        .preview-footer {
            text-align: center;
            padding-top: var(--sp-3);
            border-top: 1px dashed #ccc;
            margin-top: var(--sp-3);
            font-size: var(--font-xs);
            color: #666;
        }
        
        .preview-actions {
            display: flex;
            gap: var(--sp-2);
            padding: var(--sp-3);
            background: var(--bg-tertiary);
        }
        
        .preview-actions .btn {
            flex: 1;
        }
        
        /* Success Modal */
        .success-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            z-index: 300;
            align-items: center;
            justify-content: center;
            padding: var(--sp-4);
        }
        
        .success-modal.active {
            display: flex;
        }
        
        .success-content {
            background: var(--bg-secondary);
            padding: var(--sp-5);
            border-radius: var(--radius-lg);
            text-align: center;
            max-width: 320px;
            width: 100%;
        }
        
        .success-icon {
            width: var(--sp-7);
            height: var(--sp-7);
            background: linear-gradient(135deg, var(--success), var(--success-dark));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--sp-4);
            box-shadow: 0 8px 21px rgba(16, 185, 129, 0.3);
        }
        
        .success-icon svg {
            width: 40px;
            height: 40px;
            stroke: white;
        }
        
        .success-title {
            font-size: var(--font-xl);
            font-weight: 700;
            margin-bottom: var(--sp-2);
            color: var(--success);
        }
        
        .success-number {
            font-size: var(--font-sm);
            color: var(--text-secondary);
            margin-bottom: var(--sp-4);
        }
        
        /* Toast */
        .toast-container {
            position: fixed;
            top: 70px;
            left: var(--sp-3);
            right: var(--sp-3);
            z-index: 400;
        }
        
        .toast {
            background: var(--bg-secondary);
            padding: var(--sp-3) var(--sp-4);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            margin-bottom: var(--sp-2);
            font-size: var(--font-sm);
            animation: toastIn 0.2s ease;
            border-right: 4px solid;
        }
        
        .toast.success { border-color: var(--success); }
        .toast.error { border-color: var(--danger); }
        .toast.warning { border-color: var(--warning); }
        
        @keyframes toastIn {
            from { transform: translateY(-20px); opacity: 0; }
        }
        
        /* Empty Cart */
        .empty-cart {
            text-align: center;
            padding: var(--sp-5);
            color: var(--text-muted);
        }
        
        .empty-cart svg {
            width: var(--sp-6);
            height: var(--sp-6);
            margin-bottom: var(--sp-3);
            opacity: 0.5;
        }
        
        @media (min-width: 600px) {
            .products-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        
        @media (min-width: 900px) {
            .products-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="pos-header">
        <div class="pos-header-title">
            <a href="javascript:void(0)" onclick="goBack()" class="back-link">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
            </a>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
            </svg>
            صندوق فروش
        </div>
        <div class="header-actions">
            <label class="theme-switch" title="تغییر تم">
                <input type="checkbox" onchange="toggleTheme()" id="themeToggle">
                <span class="theme-slider">
                    <span class="theme-icon sun">☀️</span>
                    <span class="theme-icon moon">🌙</span>
                </span>
            </label>
        </div>
    </header>
    
    <main class="pos-main">
        <div class="pos-content">
            <!-- Start Screen -->
            <div class="start-screen" id="startScreen">
                <div class="start-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                    </svg>
                </div>
                <h2 class="start-title">ثبت سفارش سریع</h2>
                <p class="start-desc">با یک لمس کالا اضافه کنید و سفارش ثبت کنید</p>
                <button class="btn btn-primary start-btn btn-pill" onclick="startSale()">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                    </svg>
                    شروع کنید
                </button>
            </div>
            
            <!-- Products Screen -->
            <div class="products-screen" id="productsScreen">
                <div class="search-bar">
                    <button class="btn btn-secondary btn-sm" onclick="cancelSale()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M19 12H5M12 19l-7-7 7-7"/>
                        </svg>
                        انصراف
                    </button>
                    <input type="text" id="searchInput" placeholder="جستجو کالا..." oninput="filterProducts()">
                </div>
                
                <div class="category-scroll">
                    <button class="category-btn active" onclick="filterCategory(null, this)">همه</button>
                    <?php foreach ($categories as $cat): ?>
                    <button class="category-btn" onclick="filterCategory('<?= htmlspecialchars($cat) ?>', this)"><?= htmlspecialchars($cat) ?></button>
                    <?php endforeach; ?>
                </div>
                
                <div class="products-grid" id="productsGrid">
                    <?php foreach ($products as $p): 
                        $outOfStock = $p['stock'] <= 0;
                    ?>
                    <div class="product-card <?= $outOfStock ? 'out-of-stock' : '' ?>" 
                         data-id="<?= $p['id'] ?>" 
                         data-name="<?= htmlspecialchars($p['name']) ?>" 
                         data-price="<?= $p['price'] ?>" 
                         data-stock="<?= $p['stock'] ?>"
                         data-points="<?= $p['points'] ?>"
                         data-category="<?= htmlspecialchars($p['category'] ?? '') ?>"
                         onclick="addToCart(this)">
                        <span class="qty-badge">0</span>
                        <button class="remove-badge" onclick="event.stopPropagation(); removeFromCart(<?= $p['id'] ?>)">×</button>
                        <div class="product-icon">📦</div>
                        <div class="product-name"><?= htmlspecialchars($p['name']) ?></div>
                        <div class="product-price"><?= toPersianNum(number_format($p['price'])) ?> ت</div>
                        <?php if (!$outOfStock): ?>
                        <div class="product-stock <?= $p['stock'] <= 10 ? 'low' : '' ?>">
                            موجودی: <?= toPersianNum($p['stock']) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Cart FAB -->
    <button class="cart-fab" id="cartFab" onclick="openCart()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
        </svg>
        <span id="cartBadge">۰</span> قلم
    </button>
    
    <!-- Cart Modal -->
    <div class="cart-modal" id="cartModal" onclick="closeCart()">
        <div class="cart-content" onclick="event.stopPropagation()">
            <div class="cart-header">
                <h3>🛒 سبد خرید</h3>
                <button class="cart-close" onclick="closeCart()">×</button>
            </div>
            
            <div class="cart-body">
                <div class="customer-section">
                    <label>👤 مشتری</label>
                    <?php if ($customer): ?>
                    <div class="selected-customer">
                        <div class="selected-customer-name"><?= htmlspecialchars($customer['name']) ?></div>
                        <div class="selected-customer-phone"><?= htmlspecialchars($customer['phone'] ?: 'بدون تلفن') ?></div>
                    </div>
                    <input type="hidden" id="customerId" value="<?= $customer['id'] ?>">
                    <?php else: ?>
                    <div class="customer-search-wrapper">
                        <input type="text" id="customerSearch" class="customer-search-input" placeholder="🔍 جستجوی نام، تلفن یا کد مشتری..." autocomplete="off">
                        <div id="customerResults" class="customer-results"></div>
                        <input type="hidden" id="customerId" value="">
                        <div id="selectedCustomerDisplay" class="selected-customer" style="display: none;">
                            <div class="selected-customer-info">
                                <div class="selected-customer-name"></div>
                                <div class="selected-customer-phone"></div>
                            </div>
                            <button type="button" class="change-customer-btn" onclick="clearCustomer()">تغییر</button>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div id="cartItems"></div>
            </div>
            
            <div class="cart-footer">
                <div class="cart-summary">
                    <div class="cart-summary-row">
                        <span>تعداد کل:</span>
                        <span id="totalQty">۰ عدد</span>
                    </div>
                    <div class="cart-summary-row">
                        <span>امتیاز:</span>
                        <span id="totalPoints">۰</span>
                    </div>
                    <div class="cart-summary-row total">
                        <span>جمع کل:</span>
                        <span id="totalAmount">۰ تومان</span>
                    </div>
                </div>
                <button class="btn btn-success submit-btn" onclick="showPreview()">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                    مشاهده پیش‌فاکتور
                </button>
            </div>
        </div>
    </div>
    
    <!-- Preview Modal -->
    <div class="preview-modal" id="previewModal">
        <div class="preview-content">
            <div class="preview-receipt" id="previewReceipt">
                <div class="preview-header">
                    <h2>پخش برادران ۳</h2>
                    <p>پیش‌فاکتور فروش</p>
                </div>
                <div class="preview-info">
                    <div><strong>تاریخ:</strong> <span id="previewDate"></span></div>
                    <div><strong>ساعت:</strong> <span id="previewTime"></span></div>
                    <div><strong>مشتری:</strong> <span id="previewCustomer"></span></div>
                    <div><strong>فروشنده:</strong> <?= htmlspecialchars($user['full_name']) ?></div>
                </div>
                <div class="preview-items" id="previewItems"></div>
                <div class="preview-total">
                    <span>جمع کل:</span>
                    <span id="previewTotal"></span>
                </div>
                <div class="preview-footer">
                    با تشکر از خرید شما
                </div>
            </div>
            <div class="preview-actions">
                <button class="btn btn-secondary" onclick="closePreview()">ویرایش</button>
                <button class="btn btn-success" onclick="submitInvoice()">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="20 6 9 17 4 12"/>
                    </svg>
                    ثبت نهایی
                </button>
            </div>
        </div>
    </div>
    
    <!-- Success Modal -->
    <div class="success-modal" id="successModal">
        <div class="success-content">
            <div class="success-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </div>
            <h2 class="success-title">ثبت شد! ✅</h2>
            <p class="success-number">شماره فاکتور: <strong id="invoiceNumber"></strong></p>
            <button class="btn btn-success btn-block" onclick="sendToWhatsApp()" style="background: #25D366;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                ارسال به واتساپ
            </button>
            <button class="btn btn-primary btn-block mt-2" onclick="newSale()">سفارش جدید</button>
            <a href="invoices.php" class="btn btn-secondary btn-block mt-2">مشاهده فاکتورها</a>
        </div>
    </div>
    
    <div class="toast-container" id="toastContainer"></div>
    
    <script>
        let cart = [];
        let isSubmitting = false;
        let lastInvoiceData = null;
        const visitId = <?= $visitId ?>;
        const preCustomer = <?= $customerId ?>;
        let searchTimeout = null;
        
        // Initialize selectedCustomerData from PHP if customer is preselected
        <?php if ($customer): ?>
        let selectedCustomerData = {
            id: <?= $customer['id'] ?>,
            name: '<?= addslashes($customer['name']) ?>',
            phone: '<?= addslashes($customer['phone'] ?? '') ?>',
            address: '<?= addslashes($customer['address'] ?? '') ?>'
        };
        <?php else: ?>
        let selectedCustomerData = null;
        <?php endif; ?>
        
        // Customer Search
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('customerSearch');
            const resultsDiv = document.getElementById('customerResults');
            
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const query = this.value.trim();
                    
                    if (searchTimeout) clearTimeout(searchTimeout);
                    
                    if (query.length < 2) {
                        resultsDiv.classList.remove('show');
                        return;
                    }
                    
                    searchTimeout = setTimeout(() => {
                        searchCustomers(query);
                    }, 300);
                });
                
                searchInput.addEventListener('focus', function() {
                    if (this.value.trim().length >= 2) {
                        resultsDiv.classList.add('show');
                    }
                });
                
                // Close on click outside
                document.addEventListener('click', function(e) {
                    if (!e.target.closest('.customer-search-wrapper')) {
                        resultsDiv.classList.remove('show');
                    }
                });
            }
        });
        
        async function searchCustomers(query) {
            const resultsDiv = document.getElementById('customerResults');
            
            try {
                const response = await fetch(`api/customers.php?search=${encodeURIComponent(query)}&limit=20`);
                const data = await response.json();
                
                if (data.success && data.customers.length > 0) {
                    // Store customers data for reference
                    window.searchedCustomers = {};
                    data.customers.forEach(c => {
                        window.searchedCustomers[c.id] = c;
                    });
                    
                    resultsDiv.innerHTML = data.customers.map(c => `
                        <div class="customer-result-item" onclick="selectCustomerById(${c.id})">
                            <div class="customer-result-name">${escapeHtml(c.name)}</div>
                            <div class="customer-result-phone">${c.phone || 'بدون تلفن'}</div>
                            ${c.address ? `<div class="customer-result-address">${escapeHtml(c.address.substring(0, 50))}...</div>` : ''}
                        </div>
                    `).join('');
                } else {
                    resultsDiv.innerHTML = '<div class="customer-no-results">مشتری یافت نشد</div>';
                }
                
                resultsDiv.classList.add('show');
            } catch (err) {
                console.error('Search error:', err);
                resultsDiv.innerHTML = '<div class="customer-no-results">خطا در جستجو</div>';
                resultsDiv.classList.add('show');
            }
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text || '';
            return div.innerHTML;
        }
        
        function selectCustomerById(id) {
            const c = window.searchedCustomers[id];
            if (c) {
                selectCustomer(id, c.name, c.phone, c.address);
            }
        }
        function selectCustomer(id, name, phone, address) {
            document.getElementById('customerId').value = id;
            document.getElementById('customerSearch').style.display = 'none';
            document.getElementById('customerResults').classList.remove('show');
            
            const display = document.getElementById('selectedCustomerDisplay');
            display.querySelector('.selected-customer-name').textContent = name;
            display.querySelector('.selected-customer-phone').textContent = phone || 'بدون تلفن';
            display.style.display = 'flex';
            
            // Store customer data for later use
            selectedCustomerData = {
                id: id,
                name: name,
                phone: phone || '',
                address: address || ''
            };
            
            toast('مشتری انتخاب شد ✓', 'success');
        }
        
        function clearCustomer() {
            document.getElementById('customerId').value = '';
            document.getElementById('customerSearch').value = '';
            document.getElementById('customerSearch').style.display = 'block';
            document.getElementById('selectedCustomerDisplay').style.display = 'none';
            selectedCustomerData = null;
        }
        
        // Persian numbers
        function toPersian(n) {
            const p = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
            return String(n).replace(/\d/g, d => p[d]);
        }
        
        function formatPrice(n) {
            return toPersian(n.toLocaleString());
        }
        
        // Persian date
        function getPersianDate() {
            const d = new Date();
            return new Intl.DateTimeFormat('fa-IR').format(d);
        }
        
        function getPersianTime() {
            const d = new Date();
            return d.toLocaleTimeString('fa-IR', {hour: '2-digit', minute: '2-digit'});
        }
        
        // Go back
        function goBack() {
            if (cart.length > 0) {
                if (!confirm('سبد خرید خالی نیست. مطمئنید؟')) return;
            }
            if (document.referrer && document.referrer.includes(window.location.hostname)) {
                history.back();
            } else {
                location.href = 'dashboard.php';
            }
        }
        
        // Theme
        function toggleTheme() {
            const t = document.documentElement.getAttribute('data-theme');
            const newT = t === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', newT);
            localStorage.setItem('theme', newT);
            document.cookie = `theme=${newT};path=/;max-age=31536000`;
        }
        
        // Init theme toggle on load
        document.addEventListener('DOMContentLoaded', function() {
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            const toggle = document.getElementById('themeToggle');
            if (toggle) toggle.checked = isDark;
        });
        
        // Toast with max 2 limit
        function toast(msg, type = 'info') {
            const container = document.getElementById('toastContainer');
            const toasts = container.querySelectorAll('.toast');
            
            // Remove oldest if already 2 toasts
            if (toasts.length >= 2) {
                toasts[0].remove();
            }
            
            const t = document.createElement('div');
            t.className = `toast ${type}`;
            t.textContent = msg;
            container.appendChild(t);
            setTimeout(() => t.remove(), 2500);
        }
        
        // Start/Cancel
        function startSale() {
            document.getElementById('startScreen').style.display = 'none';
            document.getElementById('productsScreen').classList.add('active');
        }
        
        function cancelSale() {
            if (cart.length > 0 && !confirm('سبد خرید خالی نیست. مطمئنید؟')) return;
            cart = [];
            updateUI();
            document.getElementById('productsScreen').classList.remove('active');
            document.getElementById('startScreen').style.display = 'flex';
        }
        
        // Filter
        function filterProducts() {
            const q = document.getElementById('searchInput').value.toLowerCase();
            document.querySelectorAll('.product-card').forEach(c => {
                const n = c.dataset.name.toLowerCase();
                c.style.display = n.includes(q) ? '' : 'none';
            });
        }
        
        function filterCategory(cat, btn) {
            document.querySelectorAll('.category-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.querySelectorAll('.product-card').forEach(c => {
                c.style.display = (!cat || c.dataset.category === cat) ? '' : 'none';
            });
        }
        
        // Cart
        function addToCart(el) {
            if (el.classList.contains('out-of-stock')) return;
            
            const id = parseInt(el.dataset.id);
            const stock = parseInt(el.dataset.stock);
            const item = cart.find(i => i.id === id);
            
            if (item) {
                if (item.qty >= stock) {
                    toast('موجودی کافی نیست', 'warning');
                    return;
                }
                item.qty++;
            } else {
                cart.push({
                    id,
                    name: el.dataset.name,
                    price: parseInt(el.dataset.price),
                    points: parseInt(el.dataset.points || 1),
                    qty: 1,
                    stock
                });
            }
            
            updateUI();
            toast('اضافه شد ✓', 'success');
        }
        
        function removeFromCart(id) {
            cart = cart.filter(i => i.id !== id);
            updateUI();
        }
        
        function changeQty(id, d) {
            const item = cart.find(i => i.id === id);
            if (!item) return;
            
            item.qty += d;
            if (item.qty <= 0) {
                removeFromCart(id);
            } else if (item.qty > item.stock) {
                item.qty = item.stock;
                toast('موجودی کافی نیست', 'warning');
            }
            updateUI();
        }
        
        function updateUI() {
            const totalQty = cart.reduce((s, i) => s + i.qty, 0);
            const totalPts = cart.reduce((s, i) => s + (i.points * i.qty), 0);
            const totalAmt = cart.reduce((s, i) => s + (i.price * i.qty), 0);
            
            // FAB
            const fab = document.getElementById('cartFab');
            fab.classList.toggle('show', totalQty > 0);
            document.getElementById('cartBadge').textContent = toPersian(totalQty);
            
            // Summary
            document.getElementById('totalQty').textContent = toPersian(totalQty) + ' عدد';
            document.getElementById('totalPoints').textContent = toPersian(totalPts);
            document.getElementById('totalAmount').textContent = formatPrice(totalAmt) + ' تومان';
            
            // Cards
            document.querySelectorAll('.product-card').forEach(c => {
                const id = parseInt(c.dataset.id);
                const item = cart.find(i => i.id === id);
                c.classList.toggle('selected', !!item);
                c.querySelector('.qty-badge').textContent = item ? toPersian(item.qty) : '0';
            });
            
            // Cart items
            const itemsEl = document.getElementById('cartItems');
            if (cart.length === 0) {
                itemsEl.innerHTML = `
                    <div class="empty-cart">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                        </svg>
                        <p>سبد خالی است</p>
                    </div>
                `;
            } else {
                itemsEl.innerHTML = cart.map(i => `
                    <div class="cart-item">
                        <div class="cart-item-info">
                            <div class="cart-item-name">${i.name}</div>
                            <div class="cart-item-price">${formatPrice(i.price)} ت</div>
                        </div>
                        <div class="cart-item-controls">
                            <button class="qty-btn minus" onclick="changeQty(${i.id}, -1)">−</button>
                            <span class="cart-item-qty" onclick="editQty(${i.id}, ${i.stock})" title="برای ورود دستی کلیک کنید">${toPersian(i.qty)}</span>
                            <button class="qty-btn plus" onclick="changeQty(${i.id}, 1)">+</button>
                        </div>
                        <div class="cart-item-total">${formatPrice(i.price * i.qty)}</div>
                    </div>
                `).join('');
            }
        }
        
        // Manual quantity input
        function editQty(id, maxStock) {
            const current = cart.find(i => i.id === id)?.qty || 1;
            const input = prompt('تعداد را وارد کنید:', current);
            
            if (input === null) return;
            
            let newQty = parseInt(input.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)));
            
            if (isNaN(newQty) || newQty < 1) {
                toast('عدد نامعتبر', 'error');
                return;
            }
            
            if (newQty > maxStock) {
                newQty = maxStock;
                toast('حداکثر موجودی: ' + toPersian(maxStock), 'warning');
            }
            
            const item = cart.find(i => i.id === id);
            if (item) {
                item.qty = newQty;
                updateUI();
            }
        }
        
        // Cart Modal
        function openCart() {
            document.getElementById('cartModal').classList.add('active');
        }
        
        function closeCart() {
            document.getElementById('cartModal').classList.remove('active');
        }
        
        // Preview
        function showPreview() {
            const custEl = document.getElementById('customerId');
            const custId = custEl.value || custEl.getAttribute('value');
            
            if (!custId) {
                toast('لطفاً مشتری را انتخاب کنید', 'error');
                return;
            }
            
            if (cart.length === 0) {
                toast('سبد خالی است', 'error');
                return;
            }
            
            // Fill preview
            document.getElementById('previewDate').textContent = getPersianDate();
            document.getElementById('previewTime').textContent = getPersianTime();
            
            const custText = custEl.tagName === 'SELECT' 
                ? custEl.options[custEl.selectedIndex].text.split(' - ')[0]
                : document.querySelector('.selected-customer-name')?.textContent || '';
            document.getElementById('previewCustomer').textContent = custText;
            
            const totalAmt = cart.reduce((s, i) => s + (i.price * i.qty), 0);
            document.getElementById('previewTotal').textContent = formatPrice(totalAmt) + ' تومان';
            
            document.getElementById('previewItems').innerHTML = cart.map(i => `
                <div class="preview-item">
                    <span class="preview-item-name">${i.name}</span>
                    <span>${toPersian(i.qty)} × ${formatPrice(i.price)} = ${formatPrice(i.price * i.qty)}</span>
                </div>
            `).join('');
            
            closeCart();
            document.getElementById('previewModal').classList.add('active');
        }
        
        function closePreview() {
            document.getElementById('previewModal').classList.remove('active');
            openCart();
        }
        
        // Submit
        async function submitInvoice() {
            // جلوگیری از ثبت مجدد
            if (isSubmitting) return;
            
            // تأیید نهایی
            if (!confirm('آیا از ثبت نهایی این فاکتور اطمینان دارید؟')) {
                return;
            }
            
            isSubmitting = true;
            
            const custEl = document.getElementById('customerId');
            const custId = custEl.value || custEl.getAttribute('value');
            
            // نمایش loading
            const submitBtn = document.querySelector('.preview-actions .btn-success');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<span class="spinner"></span> در حال ثبت...';
            submitBtn.disabled = true;
            
            const fd = new FormData();
            fd.append('customer_id', custId);
            fd.append('visit_id', visitId || '');
            fd.append('notes', '');
            fd.append('csrf_token', '<?= $auth->getCsrfToken() ?>');
            cart.forEach(i => fd.append(`items[${i.id}]`, i.qty));
            
            try {
                const r = await fetch('api/create-invoice.php', { method: 'POST', body: fd });
                const res = await r.json();
                
                if (res.success) {
                    document.getElementById('invoiceNumber').textContent = res.invoice_number;
                    document.getElementById('previewModal').classList.remove('active');
                    document.getElementById('successModal').classList.add('active');
                    
                    // Build items text for WhatsApp
                    let itemsText = '';
                    cart.forEach((item, idx) => {
                        itemsText += `\n${idx + 1}. ${item.name} x ${item.qty}`;
                    });
                    
                    // Store invoice data for WhatsApp using selectedCustomerData
                    lastInvoiceData = {
                        number: res.invoice_number,
                        customer: selectedCustomerData?.name || 'مشتری',
                        phone: selectedCustomerData?.phone || '',
                        address: selectedCustomerData?.address || '',
                        items: itemsText,
                        total: cart.reduce((sum, i) => sum + i.qty, 0),
                        visitorName: '<?= addslashes($user['full_name']) ?>',
                        visitorCode: '<?= addslashes($user['visitor_code'] ?? '') ?>'
                    };
                    
                    // بروزرسانی موجودی در UI
                    cart.forEach(item => {
                        const card = document.querySelector(`.product-card[data-id="${item.id}"]`);
                        if (card) {
                            const newStock = parseInt(card.dataset.stock) - item.qty;
                            card.dataset.stock = newStock;
                            if (newStock <= 0) {
                                card.classList.add('out-of-stock');
                            }
                        }
                    });
                } else {
                    toast(res.message || 'خطا در ثبت', 'error');
                }
            } catch (e) {
                toast('خطا در اتصال به سرور', 'error');
            } finally {
                isSubmitting = false;
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        }
        
        function sendToWhatsApp() {
            if (!lastInvoiceData) {
                toast('اطلاعات فاکتور موجود نیست', 'error');
                return;
            }
            
            const visitorInfo = lastInvoiceData.visitorCode 
                ? `${lastInvoiceData.visitorName} (${lastInvoiceData.visitorCode})`
                : lastInvoiceData.visitorName;
            
            const text = `*سفارش جدید*
--------------------------------
شماره: ${lastInvoiceData.number}
مشتری: ${lastInvoiceData.customer}
تلفن: ${lastInvoiceData.phone || '-'}
آدرس: ${lastInvoiceData.address || '-'}
--------------------------------
کالاها:${lastInvoiceData.items}
--------------------------------
مجموع: ${lastInvoiceData.total} بسته
ویزیتور: ${visitorInfo}
--------------------------------
پخش برادران 3`;
            
            const encoded = encodeURIComponent(text);
            window.open(`https://wa.me/?text=${encoded}`, '_blank');
        }
        
        function newSale() {
            cart = [];
            updateUI();
            document.getElementById('successModal').classList.remove('active');
            document.getElementById('productsScreen').classList.remove('active');
            document.getElementById('startScreen').style.display = 'flex';
            const custEl = document.getElementById('customerId');
            if (custEl.tagName === 'SELECT') custEl.value = '';
        }
        
        // Init
        document.addEventListener('DOMContentLoaded', () => {
            const t = localStorage.getItem('theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
            updateUI();
        });
    </script>
</body>
</html>
