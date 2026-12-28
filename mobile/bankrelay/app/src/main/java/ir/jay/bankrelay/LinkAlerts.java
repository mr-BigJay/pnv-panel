package ir.jay.bankrelay;

import android.app.*;
import android.content.*;

final class LinkAlerts {
    static final String CHANNEL="panel_health";
    static boolean available(Context c){
        NotificationManager nm=c.getSystemService(NotificationManager.class);
        NotificationChannel ch=nm.getNotificationChannel(CHANNEL);
        return nm.areNotificationsEnabled() && (ch==null || ch.getImportance()!=NotificationManager.IMPORTANCE_NONE);
    }

    static synchronized void report(Context c, boolean success){
        try {
            SharedPreferences p=DirectRelay.settings(c);
            if(!p.getBoolean("enabled",false))return;
            p.edit().putBoolean("link_failed",!success).apply();
            boolean warned=p.getBoolean("link_warned",false);
            if(success!=warned || !available(c))return;
            NotificationManager nm=c.getSystemService(NotificationManager.class);
            nm.createNotificationChannel(new NotificationChannel(CHANNEL,"ارتباط با پنل",NotificationManager.IMPORTANCE_DEFAULT));
            PendingIntent open=PendingIntent.getActivity(c,83,new Intent(c,MainActivity.class)
                .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
            nm.notify(83,new Notification.Builder(c,CHANNEL)
                .setSmallIcon(success?android.R.drawable.stat_notify_sync:android.R.drawable.stat_notify_error)
                .setContentTitle(success?"ارتباط با پنل برقرار شد":"تماس با پنل ناموفق بود")
                .setContentText(success?"پنل دوباره پاسخ داد.":"اینترنت، اتصال پنل و صف ارسال را بررسی کنید.")
                .setContentIntent(open).setAutoCancel(true).build());
            p.edit().putBoolean("link_warned",!success).apply();
        } catch(RuntimeException ignored){ /* Notifications must never block the queue. */ }
    }
}
