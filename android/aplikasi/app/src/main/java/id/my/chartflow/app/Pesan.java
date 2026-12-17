package id.my.chartflow.app;

import androidx.annotation.NonNull;

import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

/**
 * APK 2.6: menerima notifikasi instan dari server ChartFlow lewat Firebase Cloud Messaging.
 * Server mengirim pesan data berisi satu isi kotak masuk (n, at, k, title, text, url); Notifikasi.dariPush menampilkannya.
 */
public class Pesan extends FirebaseMessagingService {

    @Override
    public void onNewToken(@NonNull String t) {
        Notifikasi.pref(this).edit().putString(Notifikasi.K_FCM, t).remove(Notifikasi.K_FCM_KIRIM).apply();
        Notifikasi.jadwalkan(this, true); // token baru dikirim ke server pada pemeriksaan berikutnya
    }

    @Override
    public void onMessageReceived(@NonNull RemoteMessage m) {
        Notifikasi.dariPush(this, m.getData());
    }
}
