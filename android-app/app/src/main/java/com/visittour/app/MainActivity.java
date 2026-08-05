package com.visittour.app;

import android.Manifest;
import android.annotation.SuppressLint;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Bitmap;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.PermissionRequest;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

import androidx.activity.OnBackPressedCallback;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.app.ActivityCompat;
import androidx.core.content.ContextCompat;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;

/**
 * پوسته اپ: سایت مدیریت تور ویزیت را در WebView نمایش می‌دهد و
 * امکانات بومی (GPS، تماس، نقشه، کشیدن برای تازه‌سازی) را فراهم می‌کند.
 */
public class MainActivity extends AppCompatActivity {

    public static final String PREFS = "visittour";
    public static final String KEY_URL = "site_url";

    private static final int REQ_LOCATION = 101;
    private static final int REQ_LOCATION_JS = 102;

    private WebView web;
    private SwipeRefreshLayout refresh;
    private LocationBridge geoBridge;

    /** درخواست معلقِ لوکیشن از صفحه وب تا بعد از گرفتن مجوز اندروید پاسخ داده شود */
    private String pendingGeoOrigin;
    private GeolocationPermissions.Callback pendingGeoCallback;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        String url = getSharedPreferences(PREFS, MODE_PRIVATE).getString(KEY_URL, null);
        if (url == null || url.isEmpty()) {
            startActivity(new Intent(this, SetupActivity.class));
            finish();
            return;
        }

        setContentView(R.layout.activity_main);
        refresh = findViewById(R.id.refresh);
        web = findViewById(R.id.web);

        setupWebView();
        refresh.setOnRefreshListener(() -> web.reload());

        if (savedInstanceState == null) {
            web.loadUrl(url);
        } else {
            web.restoreState(savedInstanceState);
        }

        // دکمه بازگشت: اول در تاریخچه صفحات عقب برود، بعد خروج
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                if (web.canGoBack()) {
                    web.goBack();
                } else {
                    setEnabled(false);
                    getOnBackPressedDispatcher().onBackPressed();
                }
            }
        });
    }

    @SuppressLint("SetJavaScriptEnabled")
    private void setupWebView() {
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);        // localStorage: تم و صف آفلاین ویزیت‌ها
        s.setDatabaseEnabled(true);
        s.setGeolocationEnabled(true);       // ثبت لوکیشن مغازه
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setSupportZoom(false);
        s.setBuiltInZoomControls(false);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setCacheMode(WebSettings.LOAD_DEFAULT);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            // اجازه می‌دهد WebView تم شب دستگاه را به صفحه اعلام کند (prefers-color-scheme).
            // چون CSS ما خودش حالت تاریک دارد، WebView رنگ‌ها را دستکاری نمی‌کند.
            s.setAlgorithmicDarkeningAllowed(true);
        }

        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, true);

        // پل موقعیت‌یابی بومی (برای سایت‌های بدون HTTPS که geolocation مرورگر کار نمی‌کند)
        geoBridge = new LocationBridge(this, web);
        web.addJavascriptInterface(geoBridge, "AndroidApp");

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest req) {
                Uri uri = req.getUrl();
                String scheme = uri.getScheme() == null ? "" : uri.getScheme();

                // تماس تلفنی و پیامک با برنامه‌های خود گوشی
                if (scheme.equals("tel") || scheme.equals("sms") || scheme.equals("mailto")) {
                    openExternal(uri);
                    return true;
                }

                // لینک نقشه در اپ گوگل‌مپ باز شود
                String host = uri.getHost() == null ? "" : uri.getHost();
                if (host.contains("google.com") && uri.toString().contains("maps")
                        || host.contains("maps.google.com") || host.contains("goo.gl")) {
                    openExternal(uri);
                    return true;
                }

                // بقیه لینک‌های سایت خودمان داخل اپ بمانند
                String site = getSharedPreferences(PREFS, MODE_PRIVATE).getString(KEY_URL, "");
                Uri siteUri = Uri.parse(site);
                if (siteUri.getHost() != null && siteUri.getHost().equals(uri.getHost())) {
                    return false;
                }

                openExternal(uri);
                return true;
            }

            @Override
            public void onPageStarted(WebView view, String url, Bitmap favicon) {
                refresh.setRefreshing(true);
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                refresh.setRefreshing(false);
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest req, android.webkit.WebResourceError err) {
                if (req.isForMainFrame()) {
                    refresh.setRefreshing(false);
                    showConnectionError();
                }
            }
        });

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback cb) {
                if (hasLocationPermission()) {
                    cb.invoke(origin, true, true);
                    return;
                }
                pendingGeoOrigin = origin;
                pendingGeoCallback = cb;
                ActivityCompat.requestPermissions(MainActivity.this, new String[]{
                        Manifest.permission.ACCESS_FINE_LOCATION,
                        Manifest.permission.ACCESS_COARSE_LOCATION,
                }, REQ_LOCATION);
            }

            @Override
            public void onPermissionRequest(PermissionRequest request) {
                request.deny();
            }
        });
    }

    private boolean hasLocationPermission() {
        return ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION)
                == PackageManager.PERMISSION_GRANTED;
    }

    /** صفحه وب از طریق پل بومی درخواست موقعیت داده است. */
    void nativeLocationRequested() {
        if (hasLocationPermission()) {
            geoBridge.start();
        } else {
            ActivityCompat.requestPermissions(this, new String[]{
                    Manifest.permission.ACCESS_FINE_LOCATION,
                    Manifest.permission.ACCESS_COARSE_LOCATION,
            }, REQ_LOCATION_JS);
        }
    }

    @Override
    public void onRequestPermissionsResult(int code, @NonNull String[] perms, @NonNull int[] results) {
        super.onRequestPermissionsResult(code, perms, results);
        boolean granted = results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED;

        if (code == REQ_LOCATION_JS) {
            if (granted) {
                geoBridge.start();
            } else {
                geoBridge.fail("permission");
                Toast.makeText(this, R.string.location_denied, Toast.LENGTH_LONG).show();
            }
            return;
        }

        if (code != REQ_LOCATION || pendingGeoCallback == null) return;

        pendingGeoCallback.invoke(pendingGeoOrigin, granted, true);
        pendingGeoCallback = null;
        pendingGeoOrigin = null;

        if (!granted) {
            Toast.makeText(this, R.string.location_denied, Toast.LENGTH_LONG).show();
        }
    }

    @Override
    protected void onDestroy() {
        if (geoBridge != null) geoBridge.release();
        super.onDestroy();
    }

    private void openExternal(Uri uri) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (Exception e) {
            Toast.makeText(this, R.string.no_app_found, Toast.LENGTH_SHORT).show();
        }
    }

    private void showConnectionError() {
        new AlertDialog.Builder(this)
                .setTitle(R.string.conn_error_title)
                .setMessage(R.string.conn_error_msg)
                .setPositiveButton(R.string.retry, (d, w) -> web.reload())
                .setNeutralButton(R.string.change_address, (d, w) -> {
                    startActivity(new Intent(this, SetupActivity.class));
                    finish();
                })
                .setNegativeButton(R.string.close, null)
                .show();
    }

    @Override
    protected void onSaveInstanceState(@NonNull Bundle out) {
        super.onSaveInstanceState(out);
        if (web != null) web.saveState(out);
    }
}
