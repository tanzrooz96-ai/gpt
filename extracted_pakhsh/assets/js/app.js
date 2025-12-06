/**
 * پخش برادران ۳ - جاوااسکریپت اصلی
 */

// تنظیمات سراسری
const API_BASE = '/pakhsh/api';

// مدیریت تم
const ThemeManager = {
    init() {
        const savedTheme = localStorage.getItem('theme') || 'light';
        this.setTheme(savedTheme, false);
        
        // Set initial state of iOS switches
        const isDark = savedTheme === 'dark';
        document.querySelectorAll('.theme-switch input').forEach(input => {
            input.checked = isDark;
        });
    },
    
    setTheme(theme, saveToCookie = true) {
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('theme', theme);
        
        if (saveToCookie) {
            document.cookie = `theme=${theme};path=/;max-age=31536000`;
        }
        
        // Update all iOS switches
        const isDark = theme === 'dark';
        document.querySelectorAll('.theme-switch input').forEach(input => {
            input.checked = isDark;
        });
    },
    
    toggle() {
        const current = localStorage.getItem('theme') || 'light';
        this.setTheme(current === 'light' ? 'dark' : 'light');
    }
};

// Global toggle function for inline onclick
function toggleTheme() {
    ThemeManager.toggle();
}

// مدیریت توست
const Toast = {
    container: null,
    
    init() {
        if (!this.container) {
            this.container = document.createElement('div');
            this.container.className = 'toast-container';
            document.body.appendChild(this.container);
        }
    },
    
    show(message, type = 'info', duration = 3000) {
        this.init();
        
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        
        const icons = {
            success: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
            error: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
            warning: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            info: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
        };
        
        toast.innerHTML = `
            <span class="toast-icon">${icons[type] || icons.info}</span>
            <span class="toast-message">${message}</span>
        `;
        
        this.container.appendChild(toast);
        
        setTimeout(() => {
            toast.style.animation = 'slideOut 0.3s ease forwards';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    },
    
    success(message) { this.show(message, 'success'); },
    error(message) { this.show(message, 'error'); },
    warning(message) { this.show(message, 'warning'); },
    info(message) { this.show(message, 'info'); }
};

// مدیریت مودال
const Modal = {
    open(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    },
    
    close(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    },
    
    init() {
        // بستن با کلیک روی overlay
        document.querySelectorAll('.modal-overlay').forEach(overlay => {
            overlay.addEventListener('click', (e) => {
                if (e.target === overlay) {
                    overlay.classList.remove('active');
                    document.body.style.overflow = '';
                }
            });
        });
        
        // دکمه‌های بستن
        document.querySelectorAll('.modal-close, [data-modal-close]').forEach(btn => {
            btn.addEventListener('click', () => {
                const modal = btn.closest('.modal-overlay');
                if (modal) {
                    modal.classList.remove('active');
                    document.body.style.overflow = '';
                }
            });
        });
        
        // دکمه‌های باز کردن
        document.querySelectorAll('[data-modal]').forEach(btn => {
            btn.addEventListener('click', () => {
                const modalId = btn.dataset.modal;
                this.open(modalId);
            });
        });
    }
};

// مدیریت تب‌ها
const Tabs = {
    init() {
        document.querySelectorAll('.tabs').forEach(tabContainer => {
            const buttons = tabContainer.querySelectorAll('.tab-btn');
            const parent = tabContainer.parentElement;
            
            buttons.forEach(btn => {
                btn.addEventListener('click', () => {
                    const target = btn.dataset.tab;
                    
                    // غیرفعال کردن همه
                    buttons.forEach(b => b.classList.remove('active'));
                    parent.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
                    
                    // فعال کردن انتخاب شده
                    btn.classList.add('active');
                    const content = parent.querySelector(`#${target}`);
                    if (content) content.classList.add('active');
                });
            });
        });
    }
};

// درخواست‌های API
const API = {
    async request(endpoint, options = {}) {
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            }
        };
        
        const config = { ...defaultOptions, ...options };
        
        if (config.body && typeof config.body === 'object' && !(config.body instanceof FormData)) {
            config.body = JSON.stringify(config.body);
        }
        
        if (config.body instanceof FormData) {
            delete config.headers['Content-Type'];
        }
        
        try {
            const response = await fetch(`${API_BASE}${endpoint}`, config);
            const data = await response.json();
            
            if (!response.ok) {
                throw new Error(data.message || 'خطایی رخ داده است');
            }
            
            return data;
        } catch (error) {
            console.error('API Error:', error);
            throw error;
        }
    },
    
    get(endpoint) {
        return this.request(endpoint);
    },
    
    post(endpoint, data) {
        return this.request(endpoint, { method: 'POST', body: data });
    },
    
    put(endpoint, data) {
        return this.request(endpoint, { method: 'PUT', body: data });
    },
    
    delete(endpoint) {
        return this.request(endpoint, { method: 'DELETE' });
    }
};

// فرمت کردن اعداد
function formatNumber(num) {
    return new Intl.NumberFormat('fa-IR').format(num);
}

// تبدیل به اعداد فارسی
function toPersianNum(str) {
    const persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    return str.toString().replace(/[0-9]/g, d => persian[d]);
}

// مدیریت سایدبار موبایل
const Sidebar = {
    init() {
        const toggle = document.querySelector('.sidebar-toggle');
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.querySelector('.sidebar-overlay');
        
        if (toggle && sidebar) {
            toggle.addEventListener('click', () => {
                sidebar.classList.toggle('open');
                if (overlay) overlay.classList.toggle('show');
                document.body.style.overflow = sidebar.classList.contains('open') ? 'hidden' : '';
            });
            
            if (overlay) {
                overlay.addEventListener('click', () => {
                    sidebar.classList.remove('open');
                    overlay.classList.remove('show');
                    document.body.style.overflow = '';
                });
            }
        }
        
        // Close sidebar on nav item click (mobile)
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', () => {
                if (window.innerWidth <= 1024) {
                    sidebar?.classList.remove('open');
                    overlay?.classList.remove('show');
                    document.body.style.overflow = '';
                }
            });
        });
    }
};

// مدیریت فرم‌ها
const Forms = {
    async submit(form, endpoint, options = {}) {
        const submitBtn = form.querySelector('[type="submit"]');
        const originalText = submitBtn?.innerHTML;
        
        try {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> در حال ارسال...';
            }
            
            let data;
            if (form.querySelector('input[type="file"]')) {
                data = new FormData(form);
            } else {
                data = Object.fromEntries(new FormData(form));
            }
            
            const result = await API.post(endpoint, data);
            
            if (result.success) {
                Toast.success(result.message || 'عملیات با موفقیت انجام شد');
                if (options.onSuccess) options.onSuccess(result);
                if (options.resetOnSuccess) form.reset();
            } else {
                Toast.error(result.message || 'خطایی رخ داده است');
                if (options.onError) options.onError(result);
            }
            
            return result;
        } catch (error) {
            Toast.error(error.message);
            if (options.onError) options.onError(error);
            return { success: false, message: error.message };
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }
    }
};

// مدیریت جستجو با تاخیر
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// فیلتر کردن لیست
function filterList(items, query, fields) {
    query = query.toLowerCase().trim();
    if (!query) return items;
    
    return items.filter(item => {
        return fields.some(field => {
            const value = item[field];
            if (!value) return false;
            return value.toString().toLowerCase().includes(query);
        });
    });
}

// لودینگ
const Loading = {
    show(container) {
        if (typeof container === 'string') {
            container = document.querySelector(container);
        }
        if (container) {
            container.innerHTML = `
                <div class="loading-container">
                    <div class="loading-spinner"></div>
                    <p>در حال بارگذاری...</p>
                </div>
            `;
        }
    },
    
    hide(container) {
        if (typeof container === 'string') {
            container = document.querySelector(container);
        }
        const loading = container?.querySelector('.loading-container');
        if (loading) loading.remove();
    }
};

// کپی به کلیپبورد
async function copyToClipboard(text) {
    try {
        await navigator.clipboard.writeText(text);
        Toast.success('کپی شد!');
    } catch (err) {
        Toast.error('خطا در کپی کردن');
    }
}

// تایید حذف
function confirmDelete(message = 'آیا از حذف این مورد اطمینان دارید؟') {
    return new Promise(resolve => {
        if (confirm(message)) {
            resolve(true);
        } else {
            resolve(false);
        }
    });
}

// نوتیفیکیشن‌ها
const Notifications = {
    async load() {
        try {
            const data = await API.get('/notifications.php?unread=1');
            if (data.success) {
                this.updateBadge(data.notifications.length);
                this.render(data.notifications);
            }
        } catch (error) {
            console.error('Error loading notifications:', error);
        }
    },
    
    updateBadge(count) {
        const badge = document.querySelector('.notification-btn .badge');
        if (badge) {
            badge.textContent = count > 9 ? '+9' : count;
            badge.style.display = count > 0 ? 'flex' : 'none';
        }
    },
    
    render(notifications) {
        const container = document.querySelector('.notifications-dropdown');
        if (!container) return;
        
        if (notifications.length === 0) {
            container.innerHTML = '<p class="text-center text-muted p-3">نوتیفیکیشنی وجود ندارد</p>';
            return;
        }
        
        container.innerHTML = notifications.map(n => `
            <div class="notification-item ${n.is_read ? '' : 'unread'}" data-id="${n.id}">
                <div class="notification-icon ${n.type}">
                    ${this.getIcon(n.type)}
                </div>
                <div class="notification-content">
                    <h4>${n.title}</h4>
                    <p>${n.message}</p>
                    <span class="notification-time">${n.created_at}</span>
                </div>
            </div>
        `).join('');
    },
    
    getIcon(type) {
        const icons = {
            info: '📢',
            success: '✅',
            warning: '⚠️',
            alert: '🚨',
            system: '🔔'
        };
        return icons[type] || icons.info;
    },
    
    async markAsRead(id) {
        await API.post('/notifications.php', { action: 'mark_read', id });
        this.load();
    }
};

// موقعیت مکانی
const Geolocation = {
    async getCurrentPosition() {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('مرورگر شما از موقعیت‌یابی پشتیبانی نمی‌کند'));
                return;
            }
            
            navigator.geolocation.getCurrentPosition(
                position => {
                    resolve({
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy: position.coords.accuracy
                    });
                },
                error => {
                    let message = 'خطا در دریافت موقعیت';
                    switch (error.code) {
                        case error.PERMISSION_DENIED:
                            message = 'دسترسی به موقعیت رد شد';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            message = 'موقعیت در دسترس نیست';
                            break;
                        case error.TIMEOUT:
                            message = 'زمان درخواست منقضی شد';
                            break;
                    }
                    reject(new Error(message));
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0
                }
            );
        });
    }
};

// آپلود فایل
const FileUploader = {
    async upload(file, endpoint) {
        const formData = new FormData();
        formData.append('file', file);
        
        return await API.post(endpoint, formData);
    },
    
    preview(input, previewElement) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = (e) => {
                if (typeof previewElement === 'string') {
                    previewElement = document.querySelector(previewElement);
                }
                if (previewElement) {
                    previewElement.src = e.target.result;
                }
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
};

// راه‌اندازی اولیه
document.addEventListener('DOMContentLoaded', () => {
    ThemeManager.init();
    Modal.init();
    Tabs.init();
    Sidebar.init();
    
    // بارگذاری نوتیفیکیشن‌ها
    if (document.querySelector('.notification-btn')) {
        Notifications.load();
        // بروزرسانی هر 30 ثانیه
        setInterval(() => Notifications.load(), 30000);
    }
});

// صادرات برای استفاده در سایر فایل‌ها
window.App = {
    Toast,
    Modal,
    API,
    Forms,
    Loading,
    Notifications,
    Geolocation,
    FileUploader,
    formatNumber,
    toPersianNum,
    debounce,
    filterList,
    confirmDelete,
    copyToClipboard
};

// توابع سراسری برای استفاده در onclick
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
        // Reset forms in modal
        const form = modal.querySelector('form');
        if (form) form.reset();
    }
}

function showToast(message, type = 'success') {
    Toast.show(message, type);
}

function confirmAction(message, callback) {
    if (confirm(message)) {
        callback();
    }
}
