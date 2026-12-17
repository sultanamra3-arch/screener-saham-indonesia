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
import java.util.Map;

import com.google.firebase.messaging.FirebaseMessaging;

/**
 * APK 2.6: server juga mengirim notifikasi baru seketika lewat Firebase (kelas Pesan → dariPush);
 * pemeriksaan berkala di bawah tetap jalan sebagai cadangan. Nomor yang sudah tampil dicatat agar tidak dobel.
 *
 * APK 2.4: notifikasi alarm harga & peringatan portofolio.
 * Tiap ±15 menit (JobScheduler, hanya saat ada internet) aplikasi membaca /api/inbox.php memakai
 * sesi login yang sama dengan halaman, lalu menampilkan isinya sebagai notifikasi Android.
 */
public class Notifikasi extends JobService {

    static final String SITUS = "https://chartflow.my.id";
    static final int JOB_BERKALA = 7101, JOB_SEKARANG = 7102;
    static final String PREF = "notif", K_NYALA = "nyala", K_AKHIR = "akhir", K_DITANYA = "ditanya";
    static final String K_FCM = "fcm", K_FCM_KIRIM = "fcmKirim", K_FCM_WAKTU = "fcmWaktu", K_TAMPIL = "tampil";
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
        ambilToken(c);
        jadwalkan(c, true);
    }

    /** Token Firebase perangkat ini; dikirim ke server pada pemeriksaan kotak masuk berikutnya. */
    static void ambilToken(Context c) {
        final Context a = c.getApplicationContext();
        try {
            FirebaseMessaging.getInstance().getToken().addOnSuccessListener(t -> {
                if (t == null || t.isEmpty()) return;
                SharedPreferences sp = pref(a);
                if (!t.equals(sp.getString(K_FCM, null))) {
                    sp.edit().putString(K_FCM, t).remove(K_FCM_KIRIM).apply();
                    jadwalkan(a, true);
                }
            });
        } catch (Throwable ignored) { // Firebase belum siap: tetap pakai pemeriksaan berkala
        }
    }

    static void matikan(Context c) {
        final String tok = pref(c).getString(K_FCM, null);
        pref(c).edit().putBoolean(K_NYALA, false).remove(K_AKHIR).remove(K_FCM_KIRIM).remove(K_TAMPIL).apply();
        JobScheduler js = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        js.cancel(JOB_BERKALA);
        js.cancel(JOB_SEKARANG);
        final String kue = kue();
        new Thread(() -> { try { ambil(kue, "?off=1", tok); } catch (Exception ignored) { } }).start(); // server berhenti mengisi kotak masuk
    }

    /** Pasang pemeriksaan berkala (bila belum) + satu pemeriksaan segera. */
    static void jadwalkan(Context c, boolean segera) {
        if (!pref(c).getBoolean(K_NYALA, false)) return;
        if (pref(c).getString(K_FCM, null) == null) ambilToken(c);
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

    static JSONObject ambil(String kue, String query, String fcm) throws Exception {
        if (kue == null || !kue.contains("cf_sess=")) return null; // belum masuk
        HttpURLConnection h = (HttpURLConnection) new URL(SITUS + "/api/inbox.php" + query).openConnection();
        h.setConnectTimeout(15000);
        h.setReadTimeout(20000);
        h.setRequestProperty("Cookie", kue);
        h.setRequestProperty("X-ChartFlow-App", LauncherActivity.VERSI);
        h.setRequestProperty("User-Agent", "ChartFlowApp/" + LauncherActivity.VERSI + " (Android)");
        if (fcm != null) h.setRequestProperty("X-ChartFlow-FCM", fcm);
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
        String tok = sp.getString(K_FCM, null);
        boolean kirim = tok != null && (!tok.equals(sp.getString(K_FCM_KIRIM, null))
                || sp.getLong(K_FCM_WAKTU, 0) < System.currentTimeMillis() - 7 * 86400000L); // segarkan seminggu sekali
        JSONObject j = ambil(kue, "?after=" + akhir, kirim ? tok : null);
        if (j == null || !j.optBoolean("ok")) return;
        if (kirim) sp.edit().putString(K_FCM_KIRIM, tok).putLong(K_FCM_WAKTU, System.currentTimeMillis()).apply();
        long terakhir = j.optLong("last", akhir);
        if (baru) { // pertama kali: jangan munculkan tumpukan lama, mulai dari sekarang
            sp.edit().putLong(K_AKHIR, terakhir).apply();
            return;
        }
        JSONArray isi = j.optJSONArray("items");
        if (isi != null && "on".equals(status(c))) {
            buatSaluran(c);
            for (int i = 0; i < isi.length(); i++) {
                JSONObject o = isi.getJSONObject(i);
                if (!sudahTampil(sp, o.optLong("n"))) { tampilkan(c, o); catatTampil(sp, o.optLong("n")); }
            }
        }
        if (terakhir < akhir) sp.edit().remove(K_TAMPIL).apply(); // HP berganti akun: nomor mulai dari awal
        // nomor di server lebih kecil dari catatan HP (mis. akun lain masuk di HP ini): ikuti server
        long simpan = terakhir < akhir ? terakhir : Math.max(terakhir, isi == null ? terakhir : maxN(isi, terakhir));
        sp.edit().putLong(K_AKHIR, simpan).apply();
    }

    /** Notifikasi dari Firebase (APK 2.6). Dipanggil dari thread latar Pesan.onMessageReceived. */
    static synchronized void dariPush(Context c, Map<String, String> d) {
        SharedPreferences sp = pref(c);
        if (!sp.getBoolean(K_NYALA, false) || d == null || !d.containsKey("n")) return;
        long n;
        try { n = Long.parseLong(d.get("n")); } catch (Exception e) { return; }
        if (sudahTampil(sp, n)) return;
        if (sp.contains(K_AKHIR) && n <= sp.getLong(K_AKHIR, 0) && sp.contains(K_TAMPIL)) return; // sudah lewat pemeriksaan berkala
        try {
            JSONObject o = new JSONObject();
            for (Map.Entry<String, String> e : d.entrySet()) o.put(e.getKey(), e.getValue());
            o.put("n", n);
            try { o.put("at", Long.parseLong(d.get("at"))); } catch (Exception e) { o.put("at", System.currentTimeMillis() / 1000L); }
            if ("on".equals(status(c))) { buatSaluran(c); tampilkan(c, o); }
            catatTampil(sp, n);
        } catch (Exception ignored) {
        }
    }

    static boolean sudahTampil(SharedPreferences sp, long n) {
        return ("," + sp.getString(K_TAMPIL, "") + ",").contains("," + n + ",");
    }

    static void catatTampil(SharedPreferences sp, long n) {
        String s = sp.getString(K_TAMPIL, "");
        String[] a = s.isEmpty() ? new String[0] : s.split(",");
        StringBuilder b = new StringBuilder();
        for (int i = Math.max(0, a.length - 39); i < a.length; i++) b.append(a[i]).append(',');
        sp.edit().putString(K_TAMPIL, b.append(n).toString()).apply();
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
