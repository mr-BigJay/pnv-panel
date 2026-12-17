package ir.jay.bankrelay;
import android.content.*;
/** Restore Direct relay scheduling after boot or APK update; preserve the activation window. */
public final class RelayBootReceiver extends BroadcastReceiver {
 @Override public void onReceive(Context c,Intent intent){
  String action=intent.getAction();
  if(!Intent.ACTION_BOOT_COMPLETED.equals(action)&&!Intent.ACTION_MY_PACKAGE_REPLACED.equals(action))return;
  if(DirectRelay.mode(c)&&DirectRelay.settings(c).getBoolean("enabled",false))SendJob.schedule(c);
 }
}
