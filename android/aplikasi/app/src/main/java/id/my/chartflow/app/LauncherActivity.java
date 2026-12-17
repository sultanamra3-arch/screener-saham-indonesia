package id.my.chartflow.app;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.app.KeyguardManager;
import android.content.SharedPreferences;
import android.hardware.biometrics.BiometricPrompt;
import android.os.CancellationSignal;
import android.widget.Button;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.content.res.ColorStateList;
import android.graphics.Bitmap;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.PermissionRequest;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.animation.ObjectAnimator;
import android.animation.ValueAnimator;
import android.graphics.Typeface;
import android.os.SystemClock;
import android.widget.ProgressBar;
import android.widget.Toast;

import androidx.core.content.FileProvider;

import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;

/**
 * ChartFlow: membuka chartflow.my.id langsung di dalam aplikasi (WebView sendiri,
 * tanpa Chrome, tanpa bilah alamat, tanpa efek memantul). Diadaptasi dari APK SiGuru.
 */
public class LauncherActivity extends Activity {

    static final String AWAL = "https://chartflow.my.id/app/id/";
    static final String DOMAIN = "chartflow.my.id";
    static final String VERSI = "2.8";
    static final int MINTA_BERKAS = 1;
    static final int MINTA_NOTIF = 2;
    static final int MINTA_KUNCI = 3;
    /** APK 2.5: kunci sidik jari/PIN HP. Dikunci lagi bila aplikasi ditinggal lebih dari 60 detik. */
    static final long KUNCI_JEDA = 60_000;
    View tirai;
    boolean butuhKunci = true, sedangOtentik = false;
    long keluarPada = 0;
    Runnable setelahKunci;

    WebView web;
    ProgressBar bar;
    ValueCallback<Uri[]> tungguBerkas;
    WebChromeClient.FileChooserParams paramBerkas;
    String urlGagal = AWAL;
    /** Layar "Sinyal terputus" sedang tampil → buka ulang otomatis saat internet kembali. */
    volatile boolean layarGalat = false;
    ConnectivityManager.NetworkCallback pantauJaringan;
    /** APK 2.1: layar pembuka Flo, tampil sampai halaman pertama selesai dimuat. */
    View pembuka;
    long pembukaMulai;

    static final String SISIP_CETAK =
            "window.print=function(){try{ChartFlowApp.cetak(document.title||'ChartFlow')}catch(e){}};";

    /** Pengganti navigator.share (WebView tidak punya) dan unduhan berkas buatan halaman (blob:/data:). */
    static final String SISIP_BAGIKAN =
            "(function(){if(window.__cfApp)return;window.__cfApp=1;"
            + "function b64(b){return new Promise(function(ok,no){var r=new FileReader();"
            + "r.onload=function(){var s=String(r.result);ok(s.slice(s.indexOf(',')+1))};r.onerror=no;r.readAsDataURL(b)})}"
            + "try{navigator.canShare=function(d){return !!d};"
            + "navigator.share=function(d){d=d||{};var t=[d.text,d.url].filter(Boolean).join('\\n');"
            + "var f=d.files&&d.files[0];return (f?b64(f):Promise.resolve('')).then(function(s){"
            + "ChartFlowApp.bagikan(s,f?(f.type||'application/octet-stream'):'',f?(f.name||'berkas'):'',t,d.title||'')})};}catch(e){}"
            + "document.addEventListener('click',function(e){var a=e.target&&e.target.closest?e.target.closest('a[download]'):null;"
            + "if(!a)return;var h=a.getAttribute('href')||'';if(!/^(blob:|data:)/.test(h))return;"
            + "e.preventDefault();e.stopPropagation();var n=a.getAttribute('download')||'berkas';"
            + "fetch(h).then(function(r){return r.blob()}).then(function(bl){return b64(bl).then(function(s){"
            + "ChartFlowApp.simpan(s,bl.type||'application/octet-stream',n)})}).catch(function(){})},true);"
            // unduhan lewat a.click() buatan skrip (tanpa ditempel ke halaman) juga ditangkap
            + "var oc=HTMLAnchorElement.prototype.click;HTMLAnchorElement.prototype.click=function(){"
            + "var h=this.getAttribute('href')||'';if(this.hasAttribute('download')&&/^(blob:|data:)/.test(h)){"
            + "var n=this.getAttribute('download')||'berkas';fetch(h).then(function(r){return r.blob()}).then(function(bl){"
            + "return b64(bl).then(function(s){ChartFlowApp.simpan(s,bl.type||'application/octet-stream',n)})}).catch(function(){});return}"
            + "return oc.apply(this,arguments)};})();";

    @Override
    protected void onCreate(Bundle simpanan) {
        super.onCreate(simpanan);

        FrameLayout akar = new FrameLayout(this);
        web = new WebView(this);
        web.setOverScrollMode(View.OVER_SCROLL_NEVER);
        web.setBackgroundColor(0xFFF3F5FA);
        akar.addView(web, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        bar = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        bar.setMax(100);
        bar.setProgressTintList(ColorStateList.valueOf(0xFF2F5BEA));
        FrameLayout.LayoutParams lp = new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, dp(3), Gravity.TOP);
        akar.addView(bar, lp);
        if (simpanan == null) {
            pembuka = buatPembuka();
            akar.addView(pembuka, new FrameLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
            pembukaMulai = SystemClock.uptimeMillis();
            akar.postDelayed(this::tutupPembuka, 12000); // pengaman bila halaman lambat sekali
        }
        tirai = buatTirai();
        tirai.setVisibility(View.GONE);
        akar.addView(tirai, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        setContentView(akar);

        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(true);
        s.setSupportMultipleWindows(false);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setTextZoom(100);
        s.setSupportZoom(false);
        s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setUserAgentString(s.getUserAgentString() + " ChartFlowApp/" + VERSI);

        CookieManager cm = CookieManager.getInstance();
        cm.setAcceptCookie(true);
        cm.setAcceptThirdPartyCookies(web, true);

        web.addJavascriptInterface(new Jembatan(), "ChartFlowApp");
        web.setWebViewClient(new Klien());
        web.setWebChromeClient(new Krom());
        web.setDownloadListener((url, ua, cd, mime, panjang) -> unduh(url, ua, cd, mime));

        String bukaAwal = alamatDariNiat(getIntent());
        if (bukaAwal != null) {
            web.loadUrl(bukaAwal);
        } else if (simpanan == null || web.restoreState(simpanan) == null) {
            web.loadUrl(AWAL);
        }
        tampilkanGalatLama();
        pantauInternet();
        Notifikasi.jadwalkan(this, true); // APK 2.4: periksa kotak masuk notifikasi (bila dinyalakan)
    }

    /** Saat internet kembali dan layar "Sinyal terputus" tampil → buka lagi halaman yang gagal. */
    void pantauInternet() {
        try {
            ConnectivityManager cm = (ConnectivityManager) getSystemService(CONNECTIVITY_SERVICE);
            pantauJaringan = new ConnectivityManager.NetworkCallback() {
                @Override
                public void onAvailable(Network n) {
                    if (!layarGalat || web == null) return;
                    web.postDelayed(() -> { if (layarGalat && web != null) { layarGalat = false; web.loadUrl(urlGagal); } }, 1200);
                }
            };
            cm.registerDefaultNetworkCallback(pantauJaringan);
        } catch (Exception x) { pantauJaringan = null; }
    }

    // ---------- navigasi ----------

    static boolean milikChartFlow(Uri u) {
        if (u == null) return false;
        String skema = u.getScheme(), host = u.getHost();
        if (skema == null || host == null) return false;
        if (!skema.equals("https") && !skema.equals("http")) return false;
        host = host.toLowerCase();
        return host.equals(DOMAIN) || host.endsWith("." + DOMAIN);
    }

    void bukaLuar(Uri u) {
        try {
            Intent i;
            if ("intent".equals(u.getScheme())) {
                i = Intent.parseUri(u.toString(), Intent.URI_INTENT_SCHEME);
                i.addCategory(Intent.CATEGORY_BROWSABLE);
                i.setComponent(null);
                i.setSelector(null);
            } else {
                i = new Intent(Intent.ACTION_VIEW, u);
            }
            startActivity(i);
        } catch (Exception e) {
            Toast.makeText(this, "Tidak ada aplikasi untuk membuka tautan ini", Toast.LENGTH_SHORT).show();
        }
    }

    class Klien extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            // berkas APK selalu lewat pengelola unduhan, bukan halaman
            if (milikChartFlow(u) && u.getPath() != null && u.getPath().endsWith(".apk")) { bukaLuar(u); return true; }
            if (milikChartFlow(u)) return false;
            if ("about".equals(u.getScheme()) || "data".equals(u.getScheme())
                    || "blob".equals(u.getScheme())) return false;
            bukaLuar(u);
            return true;
        }

        @Override
        public void onPageStarted(WebView v, String url, Bitmap ikon) {
            bar.setVisibility(View.VISIBLE);
        }

        @Override
        public void onPageCommitVisible(WebView v, String url) {
            v.evaluateJavascript(SISIP_CETAK + SISIP_BAGIKAN, null);
        }

        @Override
        public void onPageFinished(WebView v, String url) {
            if (url != null && url.startsWith("http")) tutupPembuka();
            // APK 2.4: tawarkan notifikasi sekali, setelah pengguna masuk dan halaman aplikasi terbuka
            if (url != null && url.contains(DOMAIN + "/app/") && !Notifikasi.pref(LauncherActivity.this).getBoolean(Notifikasi.K_DITANYA, false)) {
                Notifikasi.pref(LauncherActivity.this).edit().putBoolean(Notifikasi.K_DITANYA, true).apply();
                v.postDelayed(LauncherActivity.this::mintaNotif, 2500);
            }
            v.evaluateJavascript(SISIP_CETAK + SISIP_BAGIKAN, null);
            bar.setVisibility(View.GONE);
            CookieManager.getInstance().flush();
        }

        @Override
        public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
            if (!r.isForMainFrame()) return;
            urlGagal = r.getUrl().toString();
            layarGalat = true;
            String sebab = e.getDescription() == null ? "" : e.getDescription().toString().replace("<", "");
            // Flo beristirahat (gambar disimpan di dalam APK); buka ulang otomatis saat internet kembali
            String html = "<!doctype html><html lang='id'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>"
                    + "<style>body{font-family:sans-serif;margin:0;display:flex;align-items:center;justify-content:center;"
                    + "min-height:100vh;background:#F3F5FA;color:#0F172A;text-align:center;overscroll-behavior:none}"
                    + ".k{background:#fff;border-radius:20px;padding:18px 22px 24px;margin:20px;max-width:360px;"
                    + "box-shadow:0 2px 12px rgba(15,23,42,.08)}h2{color:#2F5BEA;margin:4px 0 8px}"
                    + ".t{position:relative;width:170px;margin:0 auto 6px;transform-origin:50% 95%;animation:n 4s ease-in-out infinite}"
                    + ".t img{display:block;width:100%;height:auto}"
                    + ".z{position:absolute;left:58%;top:12%;font-weight:800;color:#93A4C4;opacity:0;animation:z 3s ease-in infinite}"
                    + ".z:nth-child(3){animation-delay:1s;font-size:18px}.z:nth-child(4){animation-delay:2s;font-size:22px}"
                    + "@keyframes n{0%,100%{transform:scale(1,1)}50%{transform:scale(1.02,1.045)}}"
                    + "@keyframes z{0%{transform:translate(0,0) scale(.6);opacity:0}20%{opacity:1}100%{transform:translate(26px,-56px) scale(1.2);opacity:0}}"
                    + "p{color:#5B6382;line-height:1.5;margin:0 0 6px}small{display:block;color:#9AA3BA;font-size:11px;margin-top:14px}"
                    + "button{background:#2F5BEA;color:#fff;border:0;border-radius:12px;padding:12px 28px;font-size:16px;margin-top:10px}"
                    + "@media (prefers-reduced-motion:reduce){.t,.z{animation:none}}</style></head><body><div class='k'>"
                    + "<div class='t'><img src='flo-istirahat.webp' alt='Flo'><b class='z'>z</b><b class='z'>z</b><b class='z'>Z</b></div>"
                    + "<h2>Sinyal sedang terputus</h2><p>Internet HP belum tersambung ke ChartFlow.</p>"
                    + "<p>Flo akan membuka ChartFlow lagi begitu internet kembali.</p>"
                    + "<button onclick='ChartFlowApp.ulang()'>Coba lagi</button><small>" + sebab + "</small></div></body></html>";
            v.loadDataWithBaseURL("file:///android_asset/", html, "text/html", "utf-8", null);
            tutupPembuka();
        }
    }

    class Krom extends WebChromeClient {
        @Override
        public void onProgressChanged(WebView v, int p) {
            bar.setProgress(p);
            bar.setVisibility(p >= 100 ? View.GONE : View.VISIBLE);
        }

        @Override
        public void onPermissionRequest(PermissionRequest req) {
            runOnUiThread(req::deny); // ChartFlow tidak memakai kamera/mikrofon
        }

        @Override
        public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
            if (tungguBerkas != null) tungguBerkas.onReceiveValue(null);
            tungguBerkas = cb;
            paramBerkas = p;
            bukaPemilih();
            return true;
        }
    }

    // ---------- berkas (pulihkan cadangan portofolio) ----------

    void bukaPemilih() {
        Intent pilih = new Intent(Intent.ACTION_GET_CONTENT);
        pilih.addCategory(Intent.CATEGORY_OPENABLE);
        pilih.setType("*/*");
        if (paramBerkas != null && paramBerkas.getMode() == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE) {
            pilih.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
        }
        try {
            startActivityForResult(Intent.createChooser(pilih, "Pilih berkas"), MINTA_BERKAS);
        } catch (ActivityNotFoundException e) {
            selesaiBerkas(null);
        }
    }

    void selesaiBerkas(Uri[] hasil) {
        if (tungguBerkas != null) tungguBerkas.onReceiveValue(hasil);
        tungguBerkas = null;
        paramBerkas = null;
    }

    @Override
    protected void onActivityResult(int kode, int hasilKode, Intent data) {
        if (kode == MINTA_KUNCI) {
            sedangOtentik = false;
            Runnable r = setelahKunci; setelahKunci = null;
            if (hasilKode == RESULT_OK && r != null) r.run();
            return;
        }
        if (kode != MINTA_BERKAS) {
            super.onActivityResult(kode, hasilKode, data);
            return;
        }
        Uri[] hasil = null;
        if (hasilKode == RESULT_OK && data != null) {
            ArrayList<Uri> daftar = new ArrayList<>();
            if (data.getClipData() != null) {
                for (int i = 0; i < data.getClipData().getItemCount(); i++) {
                    Uri u = data.getClipData().getItemAt(i).getUri();
                    if (u != null) daftar.add(u);
                }
            } else if (data.getData() != null) {
                daftar.add(data.getData());
            }
            if (!daftar.isEmpty()) hasil = daftar.toArray(new Uri[0]);
        }
        selesaiBerkas(hasil);
    }

    // ---------- unduhan & cetak ----------

    void unduh(String url, String ua, String cd, String mime) {
        String nama = URLUtil.guessFileName(url, cd, mime);
        if (!(url.startsWith("https://") || url.startsWith("http://"))) {
            Toast.makeText(this, "Unduhan ini belum bisa dari aplikasi", Toast.LENGTH_LONG).show();
            return;
        }
        if (Build.VERSION.SDK_INT < 29) {
            bukaLuar(Uri.parse(url));
            return;
        }
        try {
            DownloadManager.Request r = new DownloadManager.Request(Uri.parse(url));
            String kue = CookieManager.getInstance().getCookie(url);
            if (kue != null) r.addRequestHeader("Cookie", kue);
            r.addRequestHeader("User-Agent", ua);
            if (mime != null) r.setMimeType(mime);
            r.setTitle(nama);
            r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, nama);
            ((DownloadManager) getSystemService(DOWNLOAD_SERVICE)).enqueue(r);
            Toast.makeText(this, "Mengunduh " + nama + " (lihat folder Download)", Toast.LENGTH_LONG).show();
        } catch (Exception e) {
            bukaLuar(Uri.parse(url));
        }
    }

    class Jembatan {
        @JavascriptInterface
        public void cetak(String judul) {
            runOnUiThread(() -> {
                try {
                    String j = (judul == null || judul.trim().isEmpty()) ? "ChartFlow" : judul.trim();
                    PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
                    PrintDocumentAdapter a = web.createPrintDocumentAdapter(j);
                    pm.print(j, a, new PrintAttributes.Builder()
                            .setMediaSize(PrintAttributes.MediaSize.ISO_A4).build());
                } catch (Exception e) {
                    Toast.makeText(LauncherActivity.this, "Gagal membuka cetak", Toast.LENGTH_SHORT).show();
                }
            });
        }

        @JavascriptInterface
        public void bagikan(String b64, String mime, String nama, String teks, String judul) {
            runOnUiThread(() -> {
                try {
                    Intent i = new Intent(Intent.ACTION_SEND);
                    if (b64 != null && !b64.isEmpty()) {
                        File f = tulisCache(b64, nama);
                        Uri u = FileProvider.getUriForFile(LauncherActivity.this, getPackageName() + ".berkas", f);
                        i.setType(mime == null || mime.isEmpty() ? "application/octet-stream" : mime);
                        i.putExtra(Intent.EXTRA_STREAM, u);
                        i.setClipData(android.content.ClipData.newRawUri("", u));
                        i.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    } else {
                        i.setType("text/plain");
                    }
                    if (teks != null && !teks.isEmpty()) i.putExtra(Intent.EXTRA_TEXT, teks);
                    if (judul != null && !judul.isEmpty()) i.putExtra(Intent.EXTRA_SUBJECT, judul);
                    startActivity(Intent.createChooser(i, "Bagikan lewat"));
                } catch (Exception e) {
                    Toast.makeText(LauncherActivity.this, "Gagal membagikan", Toast.LENGTH_SHORT).show();
                }
            });
        }

        @JavascriptInterface
        public void simpan(String b64, String mime, String nama) {
            runOnUiThread(() -> simpanBerkas(b64, mime, nama));
        }

        @JavascriptInterface
        public void ulang() {
            runOnUiThread(() -> { layarGalat = false; web.loadUrl(urlGagal); });
        }

        @JavascriptInterface
        public String versi() {
            return VERSI;
        }

        // ---- APK 2.8: isi widget (portofolio / watchlist), dipilih di Pengaturan halaman ----
        @JavascriptInterface
        public String widgetIsi() {
            return Widget.isi(LauncherActivity.this);
        }

        @JavascriptInterface
        public void widgetIsiAtur(String v) {
            Widget.aturIsi(LauncherActivity.this, v);
        }

        // ---- APK 2.5: kunci sidik jari / PIN HP (tombol di Pengaturan halaman) ----
        /** "on" | "off" | "na" (HP belum punya kunci layar) */
        @JavascriptInterface
        public String kunci() {
            if (!kunciBisa()) return "na";
            return kunciPref().getBoolean("nyala", false) ? "on" : "off";
        }

        @JavascriptInterface
        public void kunciNyala() {
            runOnUiThread(() -> otentik("Aktifkan kunci ChartFlow", () -> {
                kunciPref().edit().putBoolean("nyala", true).apply(); butuhKunci = false; kabariKunci();
                Toast.makeText(LauncherActivity.this, "Kunci aktif: ChartFlow minta sidik jari/PIN saat dibuka", Toast.LENGTH_LONG).show();
            }));
        }

        @JavascriptInterface
        public void kunciMati() {
            runOnUiThread(() -> otentik("Matikan kunci ChartFlow", () -> {
                kunciPref().edit().putBoolean("nyala", false).apply(); kabariKunci();
            }));
        }

        // ---- APK 2.4: notifikasi HP (dipakai menu Alarm di halaman) ----
        /** "on" | "off" | "blocked" */
        @JavascriptInterface
        public String notif() {
            return Notifikasi.status(LauncherActivity.this);
        }

        @JavascriptInterface
        public void notifNyala() {
            runOnUiThread(LauncherActivity.this::mintaNotif);
        }

        @JavascriptInterface
        public void notifMati() {
            runOnUiThread(() -> { Notifikasi.matikan(LauncherActivity.this); kabariHalaman(); });
        }

        /** Buka Setelan notifikasi Android untuk ChartFlow (bila izin pernah ditolak). */
        @JavascriptInterface
        public void notifSetelan() {
            runOnUiThread(LauncherActivity.this::bukaSetelanNotif);
        }
    }

    /** Nyalakan notifikasi; di Android 13+ minta izin dulu. */
    void mintaNotif() {
        if (Build.VERSION.SDK_INT >= 33 && !Notifikasi.izinAda(this)) {
            if (shouldShowRequestPermissionRationale(android.Manifest.permission.POST_NOTIFICATIONS)
                    || !Notifikasi.pref(this).getBoolean("pernahMinta", false)) {
                Notifikasi.pref(this).edit().putBoolean("pernahMinta", true).apply();
                requestPermissions(new String[]{android.Manifest.permission.POST_NOTIFICATIONS}, MINTA_NOTIF);
            } else {
                bukaSetelanNotif(); // sudah ditolak permanen: hanya bisa lewat Setelan
            }
            return;
        }
        Notifikasi.nyalakan(this);
        if (!"on".equals(Notifikasi.status(this))) bukaSetelanNotif(); // notifikasi aplikasi dimatikan di Setelan
        kabariHalaman();
    }

    @Override
    public void onRequestPermissionsResult(int kode, String[] izin, int[] hasil) {
        super.onRequestPermissionsResult(kode, izin, hasil);
        if (kode != MINTA_NOTIF) return;
        if (hasil.length > 0 && hasil[0] == PackageManager.PERMISSION_GRANTED) {
            Notifikasi.nyalakan(this);
            Toast.makeText(this, "Notifikasi alarm & portofolio dinyalakan", Toast.LENGTH_SHORT).show();
        }
        kabariHalaman();
    }

    void bukaSetelanNotif() {
        try {
            Intent i;
            if (Build.VERSION.SDK_INT >= 26) {
                i = new Intent(android.provider.Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                        .putExtra(android.provider.Settings.EXTRA_APP_PACKAGE, getPackageName());
            } else {
                i = new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName()));
            }
            startActivity(i);
            Toast.makeText(this, "Nyalakan notifikasi ChartFlow di sini", Toast.LENGTH_LONG).show();
        } catch (Exception ignored) {
        }
    }

    /** Beri tahu halaman bahwa status notifikasi berubah (menu Alarm memperbarui tombolnya). */
    void kabariHalaman() {
        if (web != null) web.evaluateJavascript("window.CF_NOTIF_UBAH&&window.CF_NOTIF_UBAH('" + Notifikasi.status(this) + "')", null);
    }

    static String namaAman(String n) {
        String s = (n == null ? "" : n).replaceAll("[^A-Za-z0-9._ -]", "_").trim();
        return s.isEmpty() ? "berkas" : s;
    }

    File tulisCache(String b64, String nama) throws Exception {
        File dir = new File(getCacheDir(), "bagikan");
        if (!dir.exists()) dir.mkdirs();
        File[] lama = dir.listFiles();
        if (lama != null) for (File x : lama) x.delete();
        File f = new File(dir, namaAman(nama));
        try (java.io.FileOutputStream o = new java.io.FileOutputStream(f)) {
            o.write(android.util.Base64.decode(b64, android.util.Base64.DEFAULT));
        }
        return f;
    }

    void simpanBerkas(String b64, String mime, String nama) {
        String n = namaAman(nama);
        if (mime == null || mime.isEmpty()) mime = "application/octet-stream";
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                boolean gambar = mime.startsWith("image/");
                android.content.ContentValues cv = new android.content.ContentValues();
                cv.put(MediaStore.MediaColumns.DISPLAY_NAME, n);
                cv.put(MediaStore.MediaColumns.MIME_TYPE, mime);
                cv.put(MediaStore.MediaColumns.RELATIVE_PATH,
                        (gambar ? Environment.DIRECTORY_PICTURES : Environment.DIRECTORY_DOWNLOADS) + "/ChartFlow");
                Uri koleksi = gambar ? MediaStore.Images.Media.EXTERNAL_CONTENT_URI
                        : MediaStore.Downloads.EXTERNAL_CONTENT_URI;
                Uri u = getContentResolver().insert(koleksi, cv);
                if (u == null) throw new Exception("insert");
                try (java.io.OutputStream o = getContentResolver().openOutputStream(u)) {
                    o.write(android.util.Base64.decode(b64, android.util.Base64.DEFAULT));
                }
                Toast.makeText(this, gambar ? "Gambar disimpan di Galeri (folder ChartFlow)"
                        : "Disimpan di folder Download/ChartFlow", Toast.LENGTH_LONG).show();
            } else {
                // HP lama: tawarkan lewat menu Bagikan (bisa dipilih "Simpan ke ...")
                new Jembatan().bagikan(b64, mime, n, "", n);
            }
        } catch (Exception e) {
            Toast.makeText(this, "Gagal menyimpan berkas", Toast.LENGTH_SHORT).show();
        }
    }

    /** Tautan chartflow.my.id/app/... yang dibuka dari aplikasi lain (mis. Telegram). */
    static String alamatDariNiat(Intent i) {
        if (i == null) return null;
        Uri d = i.getData();
        if (d != null && milikChartFlow(d)) return d.toString();
        return null;
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        String u = alamatDariNiat(i);
        if (u != null && web != null) web.loadUrl(u);
    }

    // ---------- siklus hidup ----------

    @Override
    public void onBackPressed() {
        if (web != null && web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
        if (web != null) web.onPause();
    }

    @Override
    protected void onStop() {
        super.onStop();
        if (!sedangOtentik) keluarPada = SystemClock.elapsedRealtime();
        try { Widget.perbarui(this); } catch (Exception e) { /* widget tidak wajib */ }
    }

    @Override
    protected void onStart() {
        super.onStart();
        if (keluarPada > 0 && SystemClock.elapsedRealtime() - keluarPada > KUNCI_JEDA) butuhKunci = true;
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (web != null) web.onResume();
        kabariHalaman(); // mis. kembali dari Setelan notifikasi
        if (kunciPref().getBoolean("nyala", false) && kunciBisa() && butuhKunci) kunciLayar();
        else if (tirai != null) tirai.setVisibility(View.GONE);
    }

    // ---------- APK 2.5: kunci ----------

    SharedPreferences kunciPref() { return getSharedPreferences("kunci", MODE_PRIVATE); }

    boolean kunciBisa() {
        try { return ((KeyguardManager) getSystemService(KEYGUARD_SERVICE)).isDeviceSecure(); } catch (Exception e) { return false; }
    }

    void kabariKunci() {
        if (web != null) web.evaluateJavascript("window.CF_KUNCI_UBAH&&window.CF_KUNCI_UBAH('" + (kunciPref().getBoolean("nyala", false) ? "on" : "off") + "')", null);
    }

    void kunciLayar() {
        tirai.setVisibility(View.VISIBLE);
        tirai.bringToFront();
        otentik("Pakai sidik jari atau PIN HP untuk membuka", () -> { butuhKunci = false; tirai.setVisibility(View.GONE); });
    }

    /** Minta sidik jari/wajah/PIN HP, lalu jalankan ok. */
    void otentik(String sub, Runnable ok) {
        if (sedangOtentik) return;
        sedangOtentik = true;
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                BiometricPrompt.Builder b = new BiometricPrompt.Builder(this).setTitle("ChartFlow").setSubtitle(sub);
                if (Build.VERSION.SDK_INT >= 30)
                    b.setAllowedAuthenticators(android.hardware.biometrics.BiometricManager.Authenticators.BIOMETRIC_WEAK
                            | android.hardware.biometrics.BiometricManager.Authenticators.DEVICE_CREDENTIAL);
                else b.setDeviceCredentialAllowed(true);
                b.build().authenticate(new CancellationSignal(), getMainExecutor(), new BiometricPrompt.AuthenticationCallback() {
                    @Override public void onAuthenticationSucceeded(BiometricPrompt.AuthenticationResult r) { sedangOtentik = false; ok.run(); }
                    @Override public void onAuthenticationError(int kode, CharSequence pesan) { sedangOtentik = false; }
                });
            } else {
                KeyguardManager km = (KeyguardManager) getSystemService(KEYGUARD_SERVICE);
                Intent i = km.createConfirmDeviceCredentialIntent("ChartFlow", sub);
                if (i == null) { sedangOtentik = false; ok.run(); return; }
                setelahKunci = ok;
                startActivityForResult(i, MINTA_KUNCI);
            }
        } catch (Exception e) {
            sedangOtentik = false;
            Toast.makeText(this, "Kunci HP tidak tersedia", Toast.LENGTH_SHORT).show();
        }
    }

    View buatTirai() {
        FrameLayout f = new FrameLayout(this);
        f.setBackgroundColor(0xFFF3F5FA);
        f.setClickable(true); // tahan sentuhan ke halaman di belakang
        LinearLayout k = new LinearLayout(this);
        k.setOrientation(LinearLayout.VERTICAL);
        k.setGravity(Gravity.CENTER_HORIZONTAL);
        ImageView logo = new ImageView(this);
        logo.setImageResource(R.drawable.flo_kepala);
        k.addView(logo, new LinearLayout.LayoutParams(dp(96), dp(96)));
        TextView t = new TextView(this);
        t.setText("ChartFlow terkunci");
        t.setTextSize(18); t.setTypeface(Typeface.DEFAULT_BOLD); t.setTextColor(0xFF1B2733);
        t.setPadding(0, dp(14), 0, dp(18));
        k.addView(t);
        Button b = new Button(this);
        b.setText("🔓 Buka kunci");
        b.setOnClickListener(v -> kunciLayar());
        k.addView(b);
        f.addView(k, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.CENTER));
        return f;
    }

    @Override
    protected void onSaveInstanceState(Bundle keluar) {
        super.onSaveInstanceState(keluar);
        if (web != null) web.saveState(keluar);
    }

    @Override
    protected void onDestroy() {
        try { if (pantauJaringan != null) ((ConnectivityManager) getSystemService(CONNECTIVITY_SERVICE)).unregisterNetworkCallback(pantauJaringan); } catch (Exception x) { /* abaikan */ }
        if (web != null) {
            web.stopLoading();
            web.destroy();
            web = null;
        }
        super.onDestroy();
    }

    void tampilkanGalatLama() {
        try {
            File f = new File(getFilesDir(), "galat.txt");
            if (!f.exists()) return;
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            try (FileInputStream in = new FileInputStream(f)) {
                byte[] buf = new byte[4096];
                int n;
                while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
            }
            String isi = new String(b.toByteArray(), StandardCharsets.UTF_8);
            f.delete();
            if (isi.length() > 2500) isi = isi.substring(0, 2500);
            new AlertDialog.Builder(this)
                    .setTitle("Aplikasi sempat tertutup")
                    .setMessage("Tolong foto layar ini dan kirim ke Claude.\n\n" + isi)
                    .setPositiveButton("Tutup", null)
                    .show();
        } catch (Exception ignored) {
        }
    }

    /** Layar pembuka: Flo melambai + nama aplikasi + garis memuat. */
    View buatPembuka() {
        FrameLayout luar = new FrameLayout(this);
        luar.setBackgroundColor(0xFFF3F5FA);
        luar.setClickable(true);
        LinearLayout isi = new LinearLayout(this);
        isi.setOrientation(LinearLayout.VERTICAL);
        isi.setGravity(Gravity.CENTER_HORIZONTAL);

        ImageView flo = new ImageView(this);
        flo.setImageResource(R.drawable.flo_hai);
        flo.setAdjustViewBounds(true);
        isi.addView(flo, new LinearLayout.LayoutParams(dp(190), ViewGroup.LayoutParams.WRAP_CONTENT));

        TextView nama = new TextView(this);
        nama.setText("ChartFlow");
        nama.setTextColor(0xFF0F172A);
        nama.setTextSize(26);
        nama.setTypeface(Typeface.DEFAULT_BOLD);
        nama.setGravity(Gravity.CENTER);
        LinearLayout.LayoutParams lpn = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lpn.topMargin = dp(10);
        isi.addView(nama, lpn);

        TextView kata = new TextView(this);
        kata.setText("Flo sedang menyiapkan data\u2026");
        kata.setTextColor(0xFF64748B);
        kata.setTextSize(14);
        kata.setGravity(Gravity.CENTER);
        LinearLayout.LayoutParams lpk = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lpk.topMargin = dp(4);
        isi.addView(kata, lpk);

        ProgressBar garis = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        garis.setIndeterminate(true);
        garis.setIndeterminateTintList(ColorStateList.valueOf(0xFF2F5BEA));
        LinearLayout.LayoutParams lpg = new LinearLayout.LayoutParams(dp(160), dp(4));
        lpg.topMargin = dp(18);
        isi.addView(garis, lpg);

        luar.addView(isi, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.CENTER));

        // Flo muncul pelan lalu melambai (bergoyang kiri-kanan)
        isi.setAlpha(0f);
        isi.setTranslationY(dp(18));
        isi.animate().alpha(1f).translationY(0).setDuration(450).start();
        flo.post(() -> {
            flo.setPivotX(flo.getWidth() / 2f);
            flo.setPivotY(flo.getHeight() * 0.92f);
            ObjectAnimator a = ObjectAnimator.ofFloat(flo, "rotation", -4f, 4f);
            a.setDuration(650);
            a.setRepeatCount(ValueAnimator.INFINITE);
            a.setRepeatMode(ValueAnimator.REVERSE);
            a.start();
        });
        return luar;
    }

    void tutupPembuka() {
        if (pembuka == null) return;
        long sisa = 1400 - (SystemClock.uptimeMillis() - pembukaMulai); // minimal 1,4 detik agar Flo sempat terlihat
        if (sisa > 0) { pembuka.postDelayed(this::tutupPembuka, sisa); return; }
        final View p = pembuka;
        pembuka = null;
        p.animate().alpha(0f).setDuration(350).withEndAction(() -> {
            ViewGroup induk = (ViewGroup) p.getParent();
            if (induk != null) induk.removeView(p);
        }).start();
    }

    int dp(int n) {
        return Math.round(n * getResources().getDisplayMetrics().density);
    }
}
