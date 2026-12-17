package id.my.chartflow.app;

import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.res.Configuration;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.webkit.CookieManager;
import android.widget.RemoteViews;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;

/**
 * Widget layar utama. APK 2.7: tampilan berkotak (kondisi pasar, Di area beli, watchlist) dari bagian "w"
 * di /api/widget.php (memakai cookie login aplikasi). Diperbarui tiap ±30 menit, saat aplikasi ditutup, dan lewat tombol ↻.
 * Jawaban terakhir disimpan supaya widget bisa digambar ulang saat ukurannya diubah tanpa menunggu internet.
 */
public class Widget extends AppWidgetProvider {

    static final String API = "https://chartflow.my.id/api/widget.php";
    static final String SITUS = "https://chartflow.my.id";
    static final String ULANG = "id.my.chartflow.app.WIDGET_ULANG";
    static final String PREF = "widget", K_DATA = "data";

    static final int[] P = {R.id.wP0, R.id.wP1, R.id.wP2}, PD = {R.id.wP0d, R.id.wP1d, R.id.wP2d},
            PN = {R.id.wP0n, R.id.wP1n, R.id.wP2n}, PS = {R.id.wP0s, R.id.wP1s, R.id.wP2s};
    static final int[] A = {R.id.wA0, R.id.wA1, R.id.wA2}, AV = {R.id.wA0v, R.id.wA1v, R.id.wA2v}, AN = {R.id.wA0n, R.id.wA1n, R.id.wA2n};
    static final int[] W = {R.id.wW0, R.id.wW1, R.id.wW2, R.id.wW3}, WT = {R.id.wW0t, R.id.wW1t, R.id.wW2t, R.id.wW3t},
            WP = {R.id.wW0p, R.id.wW1p, R.id.wW2p, R.id.wW3p}, WC = {R.id.wW0c, R.id.wW1c, R.id.wW2c, R.id.wW3c};

    @Override
    public void onUpdate(Context c, AppWidgetManager m, int[] ids) {
        tampilSemua(c); // segera gambar dari data terakhir, lalu ambil yang baru
        perbarui(c, goAsync());
    }

    @Override
    public void onAppWidgetOptionsChanged(Context c, AppWidgetManager m, int id, Bundle o) {
        tampil(c, m, id, simpanan(c)); // ukuran berubah: atur ulang jumlah baris watchlist
    }

    @Override
    public void onReceive(Context c, Intent i) {
        if (ULANG.equals(i.getAction())) {
            perbarui(c, goAsync());
            return;
        }
        super.onReceive(c, i);
    }

    /** Dipanggil aplikasi saat ditutup supaya widget ikut segar. */
    static void perbarui(Context c) { perbarui(c, null); }

    static void perbarui(Context c, PendingResult pr) {
        final Context a = c.getApplicationContext();
        int[] ids = AppWidgetManager.getInstance(a).getAppWidgetIds(new ComponentName(a, Widget.class));
        if (ids == null || ids.length == 0) { if (pr != null) pr.finish(); return; }
        new Thread(() -> {
            JSONObject w = null;
            String pesan = null;
            try {
                HttpURLConnection h = (HttpURLConnection) new URL(API).openConnection();
                h.setConnectTimeout(10000); h.setReadTimeout(15000);
                String ck = null;
                try { ck = CookieManager.getInstance().getCookie(SITUS); } catch (Throwable e) { /* WebView belum siap */ }
                if (ck != null) h.setRequestProperty("Cookie", ck);
                h.setRequestProperty("User-Agent", "ChartFlowApp/" + LauncherActivity.VERSI + " widget");
                if (h.getResponseCode() == 200) {
                    InputStream in = h.getInputStream(); ByteArrayOutputStream b = new ByteArrayOutputStream();
                    byte[] buf = new byte[4096]; int n; while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
                    JSONObject j = new JSONObject(b.toString("UTF-8"));
                    w = j.optJSONObject("w");
                    if (w == null) pesan = "Data belum bisa dimuat. Ketuk untuk membuka ChartFlow.";
                } else {
                    pesan = "Data belum bisa dimuat. Ketuk untuk membuka ChartFlow.";
                }
                h.disconnect();
            } catch (Exception e) {
                pesan = "Tidak ada internet. Ketuk untuk membuka ChartFlow.";
            }
            SharedPreferences sp = a.getSharedPreferences(PREF, Context.MODE_PRIVATE);
            if (w != null) sp.edit().putString(K_DATA, w.toString()).apply();
            else if (simpanan(a) == null) {
                try { w = new JSONObject().put("msg", pesan); } catch (Exception ignored) { }
            }
            // gagal tapi ada data lama: tetap tampilkan data lama
            if (w != null && w.has("msg")) sp.edit().putString(K_DATA, w.toString()).apply();
            tampilSemua(a);
            if (pr != null) pr.finish();
        }).start();
    }

    static JSONObject simpanan(Context c) {
        try {
            String s = c.getSharedPreferences(PREF, Context.MODE_PRIVATE).getString(K_DATA, null);
            return s == null ? null : new JSONObject(s);
        } catch (Exception e) { return null; }
    }

    static void tampilSemua(Context c) {
        AppWidgetManager m = AppWidgetManager.getInstance(c);
        JSONObject w = simpanan(c);
        for (int id : m.getAppWidgetIds(new ComponentName(c, Widget.class))) tampil(c, m, id, w);
    }

    static PendingIntent buka(Context c, int kode, String jalur) {
        Intent i = new Intent(Intent.ACTION_VIEW, Uri.parse(jalur == null ? LauncherActivity.AWAL : SITUS + jalur), c, LauncherActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        return PendingIntent.getActivity(c, kode, i, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    /** Warna teks dari sumber daya (ikut mode gelap di Android 12+), atau nilai tetap di Android lama. */
    static void warna(Context c, RemoteViews v, int id, int res) {
        if (Build.VERSION.SDK_INT >= 31) v.setColorStateList(id, "setTextColor", res);
        else v.setTextColor(id, c.getColor(res));
    }

    static void tampil(Context c, AppWidgetManager m, int id, JSONObject w) {
        RemoteViews v = new RemoteViews(c.getPackageName(), R.layout.widget);
        v.setOnClickPendingIntent(R.id.wAkar, buka(c, 7, null));
        Intent u = new Intent(c, Widget.class).setAction(ULANG);
        v.setOnClickPendingIntent(R.id.wUlang, PendingIntent.getBroadcast(c, 8, u, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE));

        if (w == null || w.has("msg") || !w.has("pasar")) {
            v.setViewVisibility(R.id.wIsi, View.GONE);
            v.setViewVisibility(R.id.wPesan, View.VISIBLE);
            v.setTextViewText(R.id.wPesan, w == null ? "Memuat…" : w.optString("msg", "Ketuk untuk membuka ChartFlow."));
            v.setTextViewText(R.id.wJam, "");
            m.updateAppWidget(id, v);
            return;
        }
        v.setViewVisibility(R.id.wPesan, View.GONE);
        v.setViewVisibility(R.id.wIsi, View.VISIBLE);
        v.setTextViewText(R.id.wJam, w.optString("jam", ""));

        // tinggi widget (dp) → bagian mana yang muat
        Bundle o = m.getAppWidgetOptions(id);
        boolean tegak = c.getResources().getConfiguration().orientation != Configuration.ORIENTATION_LANDSCAPE;
        int tinggi = o == null ? 0 : o.getInt(tegak ? AppWidgetManager.OPTION_APPWIDGET_MAX_HEIGHT : AppWidgetManager.OPTION_APPWIDGET_MIN_HEIGHT, 0);
        if (tinggi <= 0) tinggi = 180;

        JSONArray ps = w.optJSONArray("pasar");
        for (int i = 0; i < 3; i++) {
            JSONObject p = ps == null ? null : ps.optJSONObject(i);
            if (p == null) { v.setViewVisibility(P[i], View.INVISIBLE); continue; }
            v.setViewVisibility(P[i], View.VISIBLE);
            String k = p.optString("c");
            int bg = "good".equals(k) ? R.drawable.w_chip_baik : "bad".equals(k) ? R.drawable.w_chip_buruk : R.drawable.w_chip_waspada;
            int fg = "good".equals(k) ? R.color.w_baik : "bad".equals(k) ? R.color.w_buruk : R.color.w_waspada;
            v.setInt(P[i], "setBackgroundResource", bg);
            v.setTextViewText(PN[i], p.optString("n"));
            v.setTextViewText(PS[i], p.optString("s"));
            warna(c, v, PD[i], fg);
            warna(c, v, PS[i], fg);
        }

        boolean area = tinggi >= 150;
        v.setViewVisibility(R.id.wAreaJudul, area ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.wArea, area ? View.VISIBLE : View.GONE);
        JSONArray pa = w.optJSONArray("pas");
        for (int i = 0; i < 3; i++) {
            JSONObject p = pa == null ? null : pa.optJSONObject(i);
            if (p == null) { v.setViewVisibility(A[i], View.INVISIBLE); continue; }
            v.setViewVisibility(A[i], View.VISIBLE);
            int n = p.optInt("v");
            v.setTextViewText(AV[i], String.valueOf(n));
            warna(c, v, AV[i], n > 0 ? R.color.w_baik : R.color.w_tinta);
            v.setTextViewText(AN[i], p.optString("n"));
            v.setOnClickPendingIntent(A[i], buka(c, 20 + i, "/app/" + p.optString("mk", "id") + "/#pas"));
        }

        // watchlist: tiap baris 26 dp di bawah ±170 dp bagian atas
        int baris = Math.max(0, Math.min(4, (tinggi - 182) / 26));
        JSONArray wl = w.optJSONArray("watch");
        int ada = wl == null ? 0 : wl.length();
        boolean sek = baris > 0;
        v.setViewVisibility(R.id.wSek, sek ? View.VISIBLE : View.GONE);
        v.setViewVisibility(R.id.wKosong, sek && ada == 0 ? View.VISIBLE : View.GONE);
        for (int i = 0; i < 4; i++) {
            JSONObject r = i < ada && i < baris ? wl.optJSONObject(i) : null;
            if (r == null) { v.setViewVisibility(W[i], View.GONE); continue; }
            v.setViewVisibility(W[i], View.VISIBLE);
            v.setTextViewText(WT[i], r.optString("t"));
            v.setTextViewText(WP[i], r.optString("p"));
            String ch = r.optString("c");
            v.setTextViewText(WC[i], ch.isEmpty() ? "–" : ch);
            int up = r.optInt("up", -1);
            v.setInt(WC[i], "setBackgroundResource", up == 1 ? R.drawable.w_pil_baik : up == 0 ? R.drawable.w_pil_buruk : R.drawable.w_pil_datar);
            warna(c, v, WC[i], up == 1 ? R.color.w_baik : up == 0 ? R.color.w_buruk : R.color.w_redup);
            v.setOnClickPendingIntent(W[i], buka(c, 30 + i, "/app/" + r.optString("mk", "id") + "/#t=" + r.optString("t")));
        }
        m.updateAppWidget(id, v);
    }
}
