package com.visittour.app;

import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Bundle;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

/**
 * صفحه اولین اجرا: کاربر آدرس سایت خود را وارد می‌کند و در حافظه اپ ذخیره می‌شود.
 */
public class SetupActivity extends AppCompatActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_setup);

        EditText input = findViewById(R.id.url_input);
        Button save = findViewById(R.id.save_btn);

        SharedPreferences prefs = getSharedPreferences(MainActivity.PREFS, MODE_PRIVATE);
        input.setText(prefs.getString(MainActivity.KEY_URL, ""));

        save.setOnClickListener(v -> {
            String url = normalize(input.getText().toString());
            if (url == null) {
                Toast.makeText(this, R.string.bad_url, Toast.LENGTH_LONG).show();
                return;
            }
            prefs.edit().putString(MainActivity.KEY_URL, url).apply();
            startActivity(new Intent(this, MainActivity.class));
            finish();
        });
    }

    /** آدرس را تمیز می‌کند: فاصله‌ها حذف، در نبود پروتکل https اضافه می‌شود. */
    static String normalize(String raw) {
        if (raw == null) return null;
        String url = raw.trim().replace(" ", "");
        if (url.isEmpty()) return null;

        if (!url.startsWith("http://") && !url.startsWith("https://")) {
            url = "https://" + url;
        }
        // حذف اسلش انتهایی تکراری
        while (url.endsWith("/")) {
            url = url.substring(0, url.length() - 1);
        }
        // باید حداقل یک دامنه معتبر داشته باشد
        String host = android.net.Uri.parse(url).getHost();
        if (host == null || !host.contains(".")) return null;

        return url;
    }
}
