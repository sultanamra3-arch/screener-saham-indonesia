package id.my.chartflow.app;

import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.webkit.CookieManager;
import android.widget.RemoteViews;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * APK 2.5: widget layar utama. Menampilkan kondisi pasar, jumlah Di area beli, dan watchlist akun
 * (dari /api/widget.php memakai cookie login aplikasi). Diperbarui tiap ±30 menit dan saat aplikasi ditutup.
 */
public class Widget extends AppWidgetProvider {

    static final String API = "https://chartflow.my.id/api/widget.php";

    @Override
    public void onUpdate(Context c, AppWidgetManager m, int[] ids) {
        final PendingResult pr = goAsync();
        perbarui(c, pr);
    }

    /** Dipanggil aplikasi saat ditutup supaya widget ikut segar. */
    static void perbarui(Context c) { perbarui(c, null); }

    static void perbarui(Context c, PendingResult pr) {
        final Context a = c.getApplicationContext();
        int[] ids = AppWidgetManager.getInstance(a).getAppWidgetIds(new ComponentName(a, Widget.class));
        if (ids == null || ids.length == 0) { if (pr != null) pr.finish(); return; }
        new Thread(() -> {
            String judul = "ChartFlow", isi = "Ketuk untuk membuka ChartFlow.";
            try {
                HttpURLConnection h = (HttpURLConnection) new URL(API).openConnection();
                h.setConnectTimeout(10000); h.setReadTimeout(15000);
                String ck = null;
                try { ck = CookieManager.getInstance().getCookie("https://chartflow.my.id"); } catch (Exception e) { /* WebView belum siap */ }
                if (ck != null) h.setRequestProperty("Cookie", ck);
                h.setRequestProperty("User-Agent", "ChartFlowApp/" + LauncherActivity.VERSI + " widget");
                if (h.getResponseCode() == 200) {
                    InputStream in = h.getInputStream(); ByteArrayOutputStream b = new ByteArrayOutputStream();
                    byte[] buf = new byte[4096]; int n; while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
                    JSONObject j = new JSONObject(b.toString("UTF-8"));
                    judul = j.optString("judul", judul);
                    JSONArray baris = j.optJSONArray("baris");
                    if (baris != null) {
                        StringBuilder s = new StringBuilder();
                        for (int i = 0; i < baris.length(); i++) { if (i > 0) s.append('\n'); s.append(baris.optString(i)); }
                        isi = s.toString();
                    }
                } else {
                    isi = "Data belum bisa dimuat. Ketuk untuk membuka ChartFlow.";
                }
                h.disconnect();
            } catch (Exception e) {
                isi = "Tidak ada internet. Ketuk untuk membuka ChartFlow.";
            }
            tampil(a, judul, isi);
            if (pr != null) pr.finish();
        }).start();
    }

    static void tampil(Context a, String judul, String isi) {
        AppWidgetManager m = AppWidgetManager.getInstance(a);
        int[] ids = m.getAppWidgetIds(new ComponentName(a, Widget.class));
        Intent buka = new Intent(Intent.ACTION_VIEW, Uri.parse(LauncherActivity.AWAL), a, LauncherActivity.class);
        PendingIntent pi = PendingIntent.getActivity(a, 7, buka, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        for (int id : ids) {
            RemoteViews v = new RemoteViews(a.getPackageName(), R.layout.widget);
            v.setTextViewText(R.id.wJudul, judul);
            v.setTextViewText(R.id.wIsi, isi);
            v.setOnClickPendingIntent(R.id.wAkar, pi);
            m.updateAppWidget(id, v);
        }
    }
}
