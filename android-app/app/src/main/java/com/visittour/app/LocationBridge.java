package com.visittour.app;

import android.Manifest;
import android.annotation.SuppressLint;
import android.content.Context;
import android.content.pm.PackageManager;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.webkit.JavascriptInterface;
import android.webkit.WebView;

import androidx.core.content.ContextCompat;

/**
 * پل موقعیت‌یابی بومی.
 *
 * چرا لازم است: مرورگرها navigator.geolocation را فقط روی HTTPS اجازه می‌دهند.
 * اگر سایت روی http یا آی‌پی محلی باشد، ثبت لوکیشن مغازه در وب کار نمی‌کند؛
 * این پل موقعیت را مستقیم از GPS اندروید می‌گیرد و به صفحه تحویل می‌دهد.
 */
public class LocationBridge {

    private static final long TIMEOUT_MS = 25000;

    private final MainActivity activity;
    private final WebView web;
    private final Handler handler = new Handler(Looper.getMainLooper());

    private LocationListener listener;
    private Runnable timeoutTask;
    private boolean settled;

    public LocationBridge(MainActivity activity, WebView web) {
        this.activity = activity;
        this.web = web;
    }

    /** صفحه وب با این تابع می‌فهمد داخل اپ اجرا می‌شود. */
    @JavascriptInterface
    public boolean isApp() {
        return true;
    }

    /** درخواست موقعیت از سمت جاوااسکریپت. */
    @JavascriptInterface
    public void requestLocation() {
        activity.runOnUiThread(activity::nativeLocationRequested);
    }

    /** شروع دریافت موقعیت؛ فقط وقتی مجوز گرفته شده صدا زده می‌شود. */
    @SuppressLint("MissingPermission")
    void start() {
        if (ContextCompat.checkSelfPermission(activity, Manifest.permission.ACCESS_FINE_LOCATION)
                != PackageManager.PERMISSION_GRANTED) {
            fail("permission");
            return;
        }

        LocationManager lm = (LocationManager) activity.getSystemService(Context.LOCATION_SERVICE);
        if (lm == null) {
            fail("unavailable");
            return;
        }

        stop();
        settled = false;

        listener = new LocationListener() {
            @Override
            public void onLocationChanged(Location loc) {
                deliver(loc);
            }

            @Override public void onStatusChanged(String p, int s, Bundle e) { }
            @Override public void onProviderEnabled(String p) { }
            @Override public void onProviderDisabled(String p) { }
        };

        boolean any = false;
        for (String provider : new String[]{LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER}) {
            try {
                if (lm.isProviderEnabled(provider)) {
                    lm.requestLocationUpdates(provider, 0, 0, listener, Looper.getMainLooper());
                    any = true;
                }
            } catch (Exception ignored) { }
        }

        if (!any) {
            fail("gps-off");
            return;
        }

        // اگر تا مهلت مقرر موقعیت تازه نیامد، از آخرین موقعیت شناخته‌شده استفاده کن
        timeoutTask = () -> {
            Location best = null;
            try {
                for (String provider : new String[]{LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER}) {
                    Location l = lm.getLastKnownLocation(provider);
                    if (l != null && (best == null || l.getTime() > best.getTime())) best = l;
                }
            } catch (SecurityException ignored) { }

            if (best != null) deliver(best); else fail("timeout");
        };
        handler.postDelayed(timeoutTask, TIMEOUT_MS);
    }

    private void deliver(Location loc) {
        if (settled) return;
        settled = true;
        stop();
        eval("window.onNativeLocation(" + loc.getLatitude() + "," + loc.getLongitude()
                + "," + loc.getAccuracy() + ")");
    }

    void fail(String reason) {
        if (settled) return;
        settled = true;
        stop();
        eval("window.onNativeLocationError('" + reason.replace("'", "") + "')");
    }

    private void stop() {
        if (listener != null) {
            LocationManager lm = (LocationManager) activity.getSystemService(Context.LOCATION_SERVICE);
            try {
                if (lm != null) lm.removeUpdates(listener);
            } catch (Exception ignored) { }
            listener = null;
        }
        if (timeoutTask != null) {
            handler.removeCallbacks(timeoutTask);
            timeoutTask = null;
        }
    }

    private void eval(String js) {
        activity.runOnUiThread(() -> web.evaluateJavascript(js, null));
    }

    /** آزادسازی منابع هنگام بسته شدن صفحه */
    void release() {
        stop();
    }
}
