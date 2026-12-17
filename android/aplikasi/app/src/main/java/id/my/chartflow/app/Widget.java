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
    static final int[] W = {R.id.wW0, R.id.wW1, R.id.wW2, R.id.wW3, R.id.wW4, R.id.wW5, R.id.wW6, R.id.wW7},
            WT = {R.id.wW0t, R.id.wW1t, R.id.wW2t, R.id.wW3t, R.id.wW4t, R.id.wW5t, R.id.wW6t, R.id.wW7t},
            WP = {R.id.wW0p, R.id.wW1p, R.id.wW2p, R.id.wW3p, R.id.wW4p, R.id.wW5p, R.id.wW6p, R.id.wW7p},
            WC = {R.id.wW0c, R.id.wW1c, R.id.wW2c, R.id.wW3c, R.id.wW4c, R.id.wW5c, R.id.wW6c, R.id.wW7c},
            WJ = {R.id.wJ1, R.id.wJ2};
    /** APK 2.8: isi bagian bawah widget (⚙️ Pengaturan di aplikasi): auto | porto | watch | both. */
    static final String K_ISI = "isi";

    static String isi(Context c) { return c.getSharedPreferences(PREF, Context.MODE_PRIVATE).getString(K_ISI, "auto"); }

    static void aturIsi(Context c, String v) {
        if (!"porto".equals(v) && !"watch".equals(v) && !"both".equals(v)) v = "auto";
        c.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit().putString(K_ISI, v).apply();
        tampilSemua(c.getApplicationContext());
    }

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

        // bagian bawah: portofolio dan/atau watchlist. Tiap baris (dan judul bagian) ±26 dp di bawah ±180 dp bagian atas.
        int sisa = Math.max(0, Math.min(9, (tinggi - 182) / 26));
        JSONArray po = w.optJSONArray("porto"), wl = w.optJSONArray("watch");
        int nPo = po == null ? 0 : po.length(), nWl = wl == null ? 0 : wl.length();
        String mode = isi(c);
        String[] sek = "porto".equals(mode) ? new String[]{"porto"} : "watch".equals(mode) ? new String[]{"watch"}
                : "both".equals(mode) || nPo > 0 ? new String[]{"porto", "watch"} : new String[]{"watch"};
        if (sek.length == 2 && nPo == 0 && "auto".equals(mode)) sek = new String[]{"watch"};
        for (int i = 0; i < 8; i++) v.setViewVisibility(W[i], View.GONE);
        for (int j : WJ) v.setViewVisibility(j, View.GONE);
        v.setViewVisibility(R.id.wKosong, View.GONE);
        boolean adaIsi = false;
        for (int s = 0; s < sek.length && sisa >= 2; s++) {
            boolean porto = "porto".equals(sek[s]);
            JSONArray L = porto ? po : wl;
            int n = porto ? nPo : nWl;
            if (n == 0) {
                if (sek.length == 1) { // satu bagian kosong: tampilkan ajakan
                    v.setViewVisibility(R.id.wKosong, View.VISIBLE);
                    v.setTextViewText(R.id.wKosong, porto ? "💼  Belum ada portofolio. Catat pembelian di tab Portofolio"
                            : "☆  Tandai saham dengan bintang untuk melihatnya di sini");
                    adaIsi = true;
                }
                continue;
            }
            int jatah = sisa - 1;
            if (s == 0 && sek.length == 2 && nWl > 0 && sisa >= 5) jatah = Math.min(jatah, sisa - 3); // sisakan 2 baris untuk watchlist
            int k = Math.min(Math.min(n, 4), jatah);
            v.setViewVisibility(WJ[s], View.VISIBLE);
            v.setTextViewText(WJ[s], porto ? "💼 Portofolio" + (n > k ? " (" + n + ")" : "") : "⭐ Watchlist");
            for (int i = 0; i < k; i++) {
                JSONObject r = L.optJSONObject(i);
                int slot = s * 4 + i;
                if (r == null) continue;
                v.setViewVisibility(W[slot], View.VISIBLE);
                v.setTextViewText(WT[slot], r.optString("t"));
                if (porto) {
                    String pl = r.optString("pl");
                    v.setTextViewText(WP[slot], r.optString("p") + (pl.isEmpty() ? "" : "  " + pl));
                    String kk = r.optString("c");
                    v.setInt(WC[slot], "setBackgroundResource", "bad".equals(kk) ? R.drawable.w_pil_buruk : "warn".equals(kk) ? R.drawable.w_chip_waspada : R.drawable.w_pil_baik);
                    warna(c, v, WC[slot], "bad".equals(kk) ? R.color.w_buruk : "warn".equals(kk) ? R.color.w_waspada : R.color.w_baik);
                    v.setTextViewText(WC[slot], r.optString("s"));
                    v.setOnClickPendingIntent(W[slot], buka(c, 30 + slot, "/app/" + r.optString("mk", "id") + "/#porto"));
                } else {
                    v.setTextViewText(WP[slot], r.optString("p"));
                    String ch = r.optString("c");
                    v.setTextViewText(WC[slot], ch.isEmpty() ? "–" : ch);
                    int up = r.optInt("up", -1);
                    v.setInt(WC[slot], "setBackgroundResource", up == 1 ? R.drawable.w_pil_baik : up == 0 ? R.drawable.w_pil_buruk : R.drawable.w_pil_datar);
                    warna(c, v, WC[slot], up == 1 ? R.color.w_baik : up == 0 ? R.color.w_buruk : R.color.w_redup);
                    v.setOnClickPendingIntent(W[slot], buka(c, 30 + slot, "/app/" + r.optString("mk", "id") + "/#t=" + r.optString("t")));
                }
            }
            sisa -= 1 + k;
            adaIsi = true;
        }
        v.setViewVisibility(R.id.wSek, adaIsi ? View.VISIBLE : View.GONE);
        m.updateAppWidget(id, v);
    }
}
