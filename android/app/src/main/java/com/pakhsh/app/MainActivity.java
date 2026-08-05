package com.pakhsh.app;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.ContentValues;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.net.ConnectivityManager;
import android.net.NetworkInfo;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.provider.MediaStore;
import android.text.InputType;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.DownloadListener;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

/**
 * پوسته‌ی بومی سامانه پخش.
 *
 * برنامه یک WebView است که به سرور خودِ شرکت وصل می‌شود. آدرس سرور
 * ثابت نیست و بار اول از خودِ کاربر پرسیده می‌شود، چون هر شرکت روی
 * دامنه‌ی خودش نصب می‌کند.
 *
 * چیزهایی که این پوسته نسبت به باز کردن سایت در مرورگر اضافه می‌کند:
 *   • آیکون و اجرای تمام‌صفحه بدون نوار آدرس
 *   • دکمه بازگشت سخت‌افزاری با رفتار درست (و تاییدِ خروج)
 *   • انتخاب عکس کالا از گالری یا دوربین
 *   • دانلود فایل بک‌آپ با DownloadManager سیستم
 *   • صفحه‌ی خطای فارسی وقتی سرور در دسترس نیست
 */
public class MainActivity extends Activity {

    private static final String PREFS       = "pakhsh";
    private static final String KEY_URL     = "server_url";
    private static final int    REQ_FILE    = 1001;

    private WebView     web;
    private ProgressBar bar;
    private FrameLayout root;
    private View        errorView;

    private ValueCallback<Uri[]> filePathCallback;
    private Uri cameraOutputUri;

    private long lastBackPress = 0L;
    /** آخرین آدرسی که واقعاً بارگذاری شد — برای دکمه «تلاش دوباره» */
    private String pendingUrl;

    // -----------------------------------------------------------------
    // چرخه حیات
    // -----------------------------------------------------------------
    @Override
    protected void onCreate(Bundle saved) {
        super.onCreate(saved);

        root = new FrameLayout(this);
        root.setBackgroundColor(Theme.BG);
        setContentView(root);

        String url = prefs().getString(KEY_URL, "");
        if (url.isEmpty()) {
            showSetup(null);
        } else {
            buildWebView();
            load(url);
        }
    }

    private SharedPreferences prefs() {
        return getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    // -----------------------------------------------------------------
    // صفحه‌ی تنظیم آدرس سرور (بار اول)
    // -----------------------------------------------------------------
    private void showSetup(String errorText) {
        root.removeAllViews();

        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setGravity(Gravity.CENTER);
        int pad = dp(24);
        box.setPadding(pad, pad, pad, pad);
        box.setBackgroundColor(Theme.BG);

        TextView title = new TextView(this);
        title.setText("آدرس سامانه");
        title.setTextColor(Theme.TEXT);
        title.setTextSize(TypedValue.COMPLEX_UNIT_SP, 22);
        title.setGravity(Gravity.CENTER);
        box.addView(title);

        TextView hint = new TextView(this);
        hint.setText("نشانی اینترنتی سامانه‌ی شرکت را وارد کنید. "
                + "این آدرس را مدیر سیستم به شما می‌دهد و فقط یک‌بار پرسیده می‌شود.");
        hint.setTextColor(Theme.MUTED);
        hint.setTextSize(TypedValue.COMPLEX_UNIT_SP, 14);
        hint.setGravity(Gravity.CENTER);
        hint.setPadding(0, dp(10), 0, dp(22));
        box.addView(hint);

        final EditText input = new EditText(this);
        input.setHint("example.com");
        input.setSingleLine(true);
        input.setTextColor(Theme.TEXT);
        input.setHintTextColor(Theme.FAINT);
        input.setBackgroundColor(Theme.FIELD);
        input.setInputType(InputType.TYPE_TEXT_VARIATION_URI);
        input.setTextDirection(View.TEXT_DIRECTION_LTR);
        input.setPadding(dp(14), dp(14), dp(14), dp(14));
        input.setText(prefs().getString(KEY_URL, ""));
        box.addView(input, new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));

        final TextView err = new TextView(this);
        err.setTextColor(Theme.DANGER);
        err.setTextSize(TypedValue.COMPLEX_UNIT_SP, 13);
        err.setGravity(Gravity.CENTER);
        err.setPadding(0, dp(10), 0, 0);
        if (errorText != null) {
            err.setText(errorText);
        }
        box.addView(err);

        Button go = new Button(this);
        go.setText("اتصال");
        go.setAllCaps(false);
        go.setTextColor(Theme.ON_ACCENT);
        go.setBackgroundColor(Theme.ACCENT);
        LinearLayout.LayoutParams bp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, dp(52));
        bp.topMargin = dp(18);
        box.addView(go, bp);

        go.setOnClickListener(v -> {
            String raw = input.getText().toString().trim();
            String normalized = normalizeUrl(raw);
            if (normalized == null) {
                err.setText("آدرس واردشده معتبر نیست.");
                return;
            }
            prefs().edit().putString(KEY_URL, normalized).apply();
            buildWebView();
            load(normalized);
        });

        root.addView(box, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
    }

    /**
     * آدرس واردشده را تمیز می‌کند. اگر کاربر فقط دامنه بنویسد، https
     * اضافه می‌شود — چون اکثر نصب‌ها روی https هستند و اگر نبود، خطای
     * اتصال راهنمایی‌اش می‌کند.
     *
     * نکته: وقتی خودمان https را اضافه می‌کنیم، وجود نقطه در دامنه را
     * الزامی می‌گیریم تا یک غلط تایپی («سلام») به آدرس تبدیل نشود. ولی
     * اگر کاربر خودش http:// نوشته باشد، نامِ بدون نقطه هم پذیرفته
     * می‌شود، چون شبکه‌های داخلی شرکت‌ها اغلب چنین نامی دارند
     * (مثلاً http://pakhsh-server).
     */
    static String normalizeUrl(String raw) {
        if (raw == null) {
            return null;
        }
        String s = raw.trim();
        if (s.isEmpty()) {
            return null;
        }

        boolean explicitScheme = s.startsWith("http://") || s.startsWith("https://");
        if (!explicitScheme) {
            s = "https://" + s;
        }

        Uri u = Uri.parse(s);
        String host = u.getHost();
        if (host == null || host.isEmpty()) {
            return null;
        }
        if (!explicitScheme && !host.contains(".")) {
            return null;
        }

        // حذف اسلش انتهایی تا آدرس‌ها دوتایی نشوند
        while (s.endsWith("/")) {
            s = s.substring(0, s.length() - 1);
        }
        return s;
    }

    // -----------------------------------------------------------------
    // WebView
    // -----------------------------------------------------------------
    @SuppressLint("SetJavaScriptEnabled")
    private void buildWebView() {
        root.removeAllViews();

        web = new WebView(this);
        web.setBackgroundColor(Theme.BG);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);      // IndexedDB صف آفلاین به این نیاز دارد
        s.setDatabaseEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setSupportZoom(false);
        s.setBuiltInZoomControls(false);
        s.setMediaPlaybackRequiresUserGesture(false);
        // دسترسی به فایل‌های محلی لازم نیست و بستنش سطح حمله را کم می‌کند
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        }
        s.setCacheMode(WebSettings.LOAD_DEFAULT);

        CookieManager cm = CookieManager.getInstance();
        cm.setAcceptCookie(true);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            cm.setAcceptThirdPartyCookies(web, false);
        }

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest req) {
                return handleUrl(req.getUrl());
            }

            @Override
            @SuppressWarnings("deprecation")
            public boolean shouldOverrideUrlLoading(WebView v, String url) {
                return handleUrl(Uri.parse(url));
            }

            @Override
            public void onPageFinished(WebView v, String url) {
                bar.setVisibility(View.GONE);
            }

            @Override
            public void onReceivedError(WebView v, WebResourceRequest req, WebResourceError e) {
                // فقط خطای خودِ صفحه مهم است، نه هر تصویر یا درخواست فرعی
                if (req != null && req.isForMainFrame()) {
                    showError();
                }
            }

            @Override
            @SuppressWarnings("deprecation")
            public void onReceivedError(WebView v, int code, String desc, String failingUrl) {
                if (failingUrl != null && failingUrl.equals(pendingUrl)) {
                    showError();
                }
            }
        });

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView v, int p) {
                bar.setProgress(p);
                bar.setVisibility(p >= 100 ? View.GONE : View.VISIBLE);
            }

            /** انتخاب عکس کالا: گالری یا دوربین */
            @Override
            public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb,
                                             FileChooserParams params) {
                if (filePathCallback != null) {
                    filePathCallback.onReceiveValue(null);
                }
                filePathCallback = cb;
                return openFileChooser();
            }
        });

        // بک‌آپ دیتابیس با دانلودمنیجر سیستم ذخیره شود
        web.setDownloadListener(new DownloadListener() {
            @Override
            public void onDownloadStart(String url, String userAgent, String contentDisposition,
                                        String mimeType, long contentLength) {
                downloadFile(url, userAgent, contentDisposition, mimeType);
            }
        });

        root.addView(web, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        bar = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        bar.setMax(100);
        bar.setIndeterminate(false);
        root.addView(bar, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, dp(3), Gravity.TOP));
    }

    /** لینک خارج از دامنه سرور در مرورگر باز شود، نه داخل اپ */
    private boolean handleUrl(Uri uri) {
        if (uri == null) {
            return false;
        }
        String scheme = uri.getScheme() == null ? "" : uri.getScheme();

        if (scheme.equals("tel") || scheme.equals("mailto") || scheme.equals("sms")) {
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, uri));
            } catch (ActivityNotFoundException e) {
                toast("برنامه‌ای برای این کار پیدا نشد.");
            }
            return true;
        }

        String server = prefs().getString(KEY_URL, "");
        Uri base = Uri.parse(server);
        if (base.getHost() != null && base.getHost().equalsIgnoreCase(uri.getHost())) {
            return false;   // داخل اپ بماند
        }

        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException e) {
            return false;
        }
        return true;
    }

    private void load(String url) {
        pendingUrl = url;
        if (errorView != null) {
            root.removeView(errorView);
            errorView = null;
        }
        web.loadUrl(url);
    }

    // -----------------------------------------------------------------
    // صفحه خطای اتصال
    // -----------------------------------------------------------------
    private void showError() {
        if (errorView != null) {
            return;
        }

        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setGravity(Gravity.CENTER);
        box.setBackgroundColor(Theme.BG);
        int pad = dp(24);
        box.setPadding(pad, pad, pad, pad);

        TextView t = new TextView(this);
        t.setText(isOnline()
                ? "سرور در دسترس نیست"
                : "اینترنت وصل نیست");
        t.setTextColor(Theme.TEXT);
        t.setTextSize(TypedValue.COMPLEX_UNIT_SP, 20);
        t.setGravity(Gravity.CENTER);
        box.addView(t);

        TextView d = new TextView(this);
        d.setText(isOnline()
                ? "آدرس سامانه را بررسی کنید یا کمی بعد دوباره تلاش کنید."
                : "کارهایی که ثبت کرده‌اید روی همین گوشی ذخیره شده‌اند و "
                  + "به‌محض وصل شدن اینترنت ارسال می‌شوند.");
        d.setTextColor(Theme.MUTED);
        d.setTextSize(TypedValue.COMPLEX_UNIT_SP, 14);
        d.setGravity(Gravity.CENTER);
        d.setPadding(0, dp(10), 0, dp(20));
        box.addView(d);

        Button retry = new Button(this);
        retry.setText("تلاش دوباره");
        retry.setAllCaps(false);
        retry.setTextColor(Theme.ON_ACCENT);
        retry.setBackgroundColor(Theme.ACCENT);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(200), dp(48));
        box.addView(retry, lp);
        retry.setOnClickListener(v -> load(pendingUrl != null
                ? pendingUrl : prefs().getString(KEY_URL, "")));

        Button change = new Button(this);
        change.setText("تغییر آدرس سامانه");
        change.setAllCaps(false);
        change.setTextColor(Theme.MUTED);
        change.setBackgroundColor(Color.TRANSPARENT);
        LinearLayout.LayoutParams cp = new LinearLayout.LayoutParams(dp(220), dp(46));
        cp.topMargin = dp(6);
        box.addView(change, cp);
        change.setOnClickListener(v -> showSetup(null));

        errorView = box;
        root.addView(errorView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
    }

    private boolean isOnline() {
        try {
            ConnectivityManager cm =
                    (ConnectivityManager) getSystemService(Context.CONNECTIVITY_SERVICE);
            if (cm == null) {
                return true;
            }
            NetworkInfo ni = cm.getActiveNetworkInfo();
            return ni != null && ni.isConnected();
        } catch (Exception e) {
            return true;
        }
    }

    // -----------------------------------------------------------------
    // انتخاب فایل (عکس کالا)
    // -----------------------------------------------------------------
    private boolean openFileChooser() {
        Intent pick = new Intent(Intent.ACTION_GET_CONTENT);
        pick.addCategory(Intent.CATEGORY_OPENABLE);
        pick.setType("image/*");

        Intent chooser = Intent.createChooser(pick, "انتخاب عکس کالا");

        // اگر ممکن بود، گرفتن عکس با دوربین هم کنار گالری پیشنهاد شود
        Intent capture = buildCaptureIntent();
        if (capture != null) {
            chooser.putExtra(Intent.EXTRA_INITIAL_INTENTS, new Intent[]{ capture });
        }

        try {
            startActivityForResult(chooser, REQ_FILE);
            return true;
        } catch (ActivityNotFoundException e) {
            filePathCallback = null;
            toast("برنامه‌ای برای انتخاب عکس پیدا نشد.");
            return false;
        }
    }

    /**
     * خروجی دوربین در گالری عمومی ثبت می‌شود تا نیازی به FileProvider
     * و وابستگی AndroidX نباشد.
     */
    private Intent buildCaptureIntent() {
        try {
            Intent capture = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
            if (capture.resolveActivity(getPackageManager()) == null) {
                return null;
            }
            ContentValues values = new ContentValues();
            values.put(MediaStore.Images.Media.TITLE, "pakhsh-" + System.currentTimeMillis());
            cameraOutputUri = getContentResolver()
                    .insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values);
            if (cameraOutputUri == null) {
                return null;
            }
            capture.putExtra(MediaStore.EXTRA_OUTPUT, cameraOutputUri);
            return capture;
        } catch (Exception e) {
            cameraOutputUri = null;
            return null;
        }
    }

    @Override
    protected void onActivityResult(int req, int result, Intent data) {
        if (req != REQ_FILE) {
            super.onActivityResult(req, result, data);
            return;
        }
        if (filePathCallback == null) {
            return;
        }

        Uri[] out = null;
        if (result == RESULT_OK) {
            if (data != null && data.getData() != null) {
                out = new Uri[]{ data.getData() };
            } else if (cameraOutputUri != null) {
                out = new Uri[]{ cameraOutputUri };   // عکس گرفته‌شده با دوربین
            }
        }

        filePathCallback.onReceiveValue(out);
        filePathCallback = null;
        cameraOutputUri = null;
    }

    // -----------------------------------------------------------------
    // دانلود (فایل بک‌آپ)
    // -----------------------------------------------------------------
    private void downloadFile(String url, String userAgent, String disposition, String mime) {
        try {
            DownloadManager.Request req = new DownloadManager.Request(Uri.parse(url));
            req.addRequestHeader("User-Agent", userAgent);
            // کوکی سشن لازم است وگرنه سرور فایل را نمی‌دهد
            String cookie = CookieManager.getInstance().getCookie(url);
            if (cookie != null) {
                req.addRequestHeader("Cookie", cookie);
            }
            String name = android.webkit.URLUtil.guessFileName(url, disposition, mime);
            req.setTitle(name);
            req.setNotificationVisibility(
                    DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            req.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);

            DownloadManager dm = (DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE);
            if (dm != null) {
                dm.enqueue(req);
                toast("در حال دانلود: " + name);
            }
        } catch (Exception e) {
            toast("دانلود ممکن نشد.");
        }
    }

    // -----------------------------------------------------------------
    // دکمه بازگشت
    // -----------------------------------------------------------------
    @Override
    public void onBackPressed() {
        // وب‌اپ خودش مودال/مرحله را با History مدیریت می‌کند، پس اول
        // اجازه می‌دهیم WebView عقب برود و فقط در ریشه از اپ خارج می‌شویم.
        if (web != null && web.canGoBack()) {
            web.goBack();
            return;
        }

        long now = System.currentTimeMillis();
        if (now - lastBackPress < 2000) {
            super.onBackPressed();
            return;
        }
        lastBackPress = now;
        toast("برای خروج، دوباره دکمه بازگشت را بزنید.");
    }

    // -----------------------------------------------------------------
    // نگهداری وضعیت
    // -----------------------------------------------------------------
    @Override
    protected void onPause() {
        super.onPause();
        if (web != null) {
            web.onPause();
        }
        // کوکی ورودِ ماندگار باید حتی با بسته شدن ناگهانی اپ حفظ شود
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
            CookieManager.getInstance().flush();
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (web != null) {
            web.onResume();
        }
    }

    @Override
    protected void onDestroy() {
        if (web != null) {
            root.removeView(web);
            web.destroy();
            web = null;
        }
        super.onDestroy();
    }

    // -----------------------------------------------------------------
    // ابزار
    // -----------------------------------------------------------------
    private int dp(int v) {
        return Math.round(v * getResources().getDisplayMetrics().density);
    }

    private void toast(String msg) {
        Toast.makeText(this, msg, Toast.LENGTH_SHORT).show();
    }

    /** رنگ‌های تم شب سامانه، تا پوسته بومی با وب یکدست باشد */
    static final class Theme {
        static final int BG        = Color.parseColor("#0B1220");
        static final int TEXT      = Color.parseColor("#F2EDE4");
        static final int MUTED     = Color.parseColor("#A8B2C6");
        static final int FAINT     = Color.parseColor("#6D7A92");
        static final int ACCENT    = Color.parseColor("#F5A623");
        static final int ON_ACCENT = Color.parseColor("#21160A");
        static final int DANGER    = Color.parseColor("#FF9B9B");
        static final int FIELD     = Color.parseColor("#16203A");
    }
}
