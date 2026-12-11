package id.my.chartflow.app;

import android.Manifest;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.BitmapFactory;
import android.net.Uri;
import android.os.Build;
import android.webkit.CookieManager;

import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/**
 * APK 2.4: notifikasi alarm harga & peringatan portofolio.
 * Tiap ±15 menit (JobScheduler, hanya saat ada internet) aplikasi membaca /api/inbox.php memakai
 * sesi login yang sama dengan halaman, lalu menampilkan isinya sebagai notifikasi Android.
 */
public class Notifikasi extends JobService {

    static final String SITUS = "https://chartflow.my.id";
    static final int JOB_BERKALA = 7101, JOB_SEKARANG = 7102;
    static final String PREF = "notif", K_NYALA = "nyala", K_AKHIR = "akhir", K_DITANYA = "ditanya";
    static final String SALURAN_ALARM = "alarm", SALURAN_PORTO = "porto";

    // ---------- pengaturan ----------

    static SharedPreferences pref(Context c) { return c.getSharedPreferences(PREF, MODE_PRIVATE); }

    static boolean izinAda(Context c) {
        return Build.VERSION.SDK_INT < 33
                || c.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED;
    }

    /** "on" | "off" | "blocked" (dinyalakan tapi izin Android ditolak / dimatikan di Setelan). */
    static String status(Context c) {
        if (!pref(c).getBoolean(K_NYALA, false)) return "off";
        if (!izinAda(c) || !NotificationManagerCompat.from(c).areNotificationsEnabled()) return "blocked";
        return "on";
    }

    static void nyalakan(Context c) {
        pref(c).edit().putBoolean(K_NYALA, true).apply();
        buatSaluran(c);
        jadwalkan(c, true);
    }

    static void matikan(Context c) {
        pref(c).edit().putBoolean(K_NYALA, false).remove(K_AKHIR).apply();
        JobScheduler js = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        js.cancel(JOB_BERKALA);
        js.cancel(JOB_SEKARANG);
        final String kue = kue();
        new Thread(() -> { try { ambil(kue, "?off=1"); } catch (Exception ignored) { } }).start(); // server berhenti mengisi kotak masuk
    }

    /** Pasang pemeriksaan berkala (bila belum) + satu pemeriksaan segera. */
    static void jadwalkan(Context c, boolean segera) {
        if (!pref(c).getBoolean(K_NYALA, false)) return;
        JobScheduler js = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        ComponentName kom = new ComponentName(c, Notifikasi.class);
        if (js.getPendingJob(JOB_BERKALA) == null) {
            js.schedule(new JobInfo.Builder(JOB_BERKALA, kom)
                    .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
                    .setPeriodic(15 * 60 * 1000L)
                    .setPersisted(true) // tetap jalan setelah HP dinyalakan ulang
                    .build());
        }
        if (segera) {
            js.schedule(new JobInfo.Builder(JOB_SEKARANG, kom)
                    .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
                    .setOverrideDeadline(60 * 1000L)
                    .build());
        }
    }

    static void buatSaluran(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        NotificationChannel a = new NotificationChannel(SALURAN_ALARM, "Alarm harga", NotificationManager.IMPORTANCE_HIGH);
        a.setDescription("Harga saham menyentuh alarm yang Anda pasang");
        NotificationChannel p = new NotificationChannel(SALURAN_PORTO, "Peringatan portofolio", NotificationManager.IMPORTANCE_DEFAULT);
        p.setDescription("Stop, target, dan tanda jual dari aturan metode di portofolio Anda");
        nm.createNotificationChannel(a);
        nm.createNotificationChannel(p);
    }

    // ---------- pemeriksaan ----------

    @Override
    public boolean onStartJob(JobParameters p) {
        final String kue = kue(); // CookieManager dibaca di thread utama (lebih aman di WebView lama)
        new Thread(() -> {
            boolean ulang = false;
            try { periksa(this, kue); } catch (Exception e) { ulang = true; }
            jobFinished(p, ulang && p.getJobId() == JOB_SEKARANG);
        }).start();
        return true;
    }

    @Override
    public boolean onStopJob(JobParameters p) { return true; }

    /** Cookie sesi chartflow.my.id dari WebView (sama dengan halaman). */
    static String kue() {
        try { return CookieManager.getInstance().getCookie(SITUS); } catch (Throwable t) { return null; }
    }

    static JSONObject ambil(String kue, String query) throws Exception {
        if (kue == null || !kue.contains("cf_sess=")) return null; // belum masuk
        HttpURLConnection h = (HttpURLConnection) new URL(SITUS + "/api/inbox.php" + query).openConnection();
        h.setConnectTimeout(15000);
        h.setReadTimeout(20000);
        h.setRequestProperty("Cookie", kue);
        h.setRequestProperty("X-ChartFlow-App", LauncherActivity.VERSI);
        h.setRequestProperty("User-Agent", "ChartFlowApp/" + LauncherActivity.VERSI + " (Android)");
        try {
            if (h.getResponseCode() != 200) return null; // 401: sesi habis → diam saja sampai masuk lagi
            try (InputStream in = h.getInputStream()) {
                ByteArrayOutputStream b = new ByteArrayOutputStream();
                byte[] buf = new byte[8192];
                int n;
                while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
                return new JSONObject(new String(b.toByteArray(), StandardCharsets.UTF_8));
            }
        } finally {
            h.disconnect();
        }
    }

    static synchronized void periksa(Context c, String kue) throws Exception {
        SharedPreferences sp = pref(c);
        if (!sp.getBoolean(K_NYALA, false)) return;
        boolean baru = !sp.contains(K_AKHIR);
        long akhir = sp.getLong(K_AKHIR, 0);
        JSONObject j = ambil(kue, "?after=" + akhir);
        if (j == null || !j.optBoolean("ok")) return;
        long terakhir = j.optLong("last", akhir);
        if (baru) { // pertama kali: jangan munculkan tumpukan lama, mulai dari sekarang
            sp.edit().putLong(K_AKHIR, terakhir).apply();
            return;
        }
        JSONArray isi = j.optJSONArray("items");
        if (isi != null && "on".equals(status(c))) {
            buatSaluran(c);
            for (int i = 0; i < isi.length(); i++) tampilkan(c, isi.getJSONObject(i));
        }
        // nomor di server lebih kecil dari catatan HP (mis. akun lain masuk di HP ini): ikuti server
        long simpan = terakhir < akhir ? terakhir : Math.max(terakhir, isi == null ? terakhir : maxN(isi, terakhir));
        sp.edit().putLong(K_AKHIR, simpan).apply();
    }

    static long maxN(JSONArray a, long awal) {
        long m = awal;
        for (int i = 0; i < a.length(); i++) m = Math.max(m, a.optJSONObject(i).optLong("n"));
        return m;
    }

    static void tampilkan(Context c, JSONObject o) {
        int id = (int) (o.optLong("n") % 100000);
        String judul = o.optString("title", "ChartFlow");
        String teks = o.optString("text", "");
        String jalur = o.optString("url", "/app/id/");
        if (!jalur.startsWith("/")) jalur = "/app/id/";
        Intent buka = new Intent(Intent.ACTION_VIEW, Uri.parse(SITUS + jalur), c, LauncherActivity.class);
        buka.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        PendingIntent pi = PendingIntent.getActivity(c, id, buka,
                PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0));
        boolean alarm = "alarm".equals(o.optString("k"));
        NotificationCompat.Builder b = new NotificationCompat.Builder(c, alarm ? SALURAN_ALARM : SALURAN_PORTO)
                .setSmallIcon(R.drawable.ic_notif)
                .setLargeIcon(BitmapFactory.decodeResource(c.getResources(), R.drawable.flo_kepala))
                .setColor(0xFF2F5BEA)
                .setContentTitle(judul)
                .setContentText(teks)
                .setStyle(new NotificationCompat.BigTextStyle().bigText(teks))
                .setWhen(o.optLong("at") * 1000L)
                .setShowWhen(true)
                .setPriority(alarm ? NotificationCompat.PRIORITY_HIGH : NotificationCompat.PRIORITY_DEFAULT)
                .setCategory(alarm ? NotificationCompat.CATEGORY_ALARM : NotificationCompat.CATEGORY_RECOMMENDATION)
                .setAutoCancel(true)
                .setContentIntent(pi);
        try {
            NotificationManagerCompat.from(c).notify("cf", id, b.build());
        } catch (SecurityException ignored) { // izin dicabut di tengah jalan
        }
    }
}
