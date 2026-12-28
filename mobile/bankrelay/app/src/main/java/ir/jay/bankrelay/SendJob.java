package ir.jay.bankrelay;
import android.app.job.*;
import android.content.*;
import android.database.Cursor;
import java.util.concurrent.atomic.AtomicBoolean;
public class SendJob extends JobService {
 private static final AtomicBoolean running=new AtomicBoolean(false);
 private volatile boolean stopped;
 private static volatile int activeJob=-1;
 private static final int IMMEDIATE=11, PERIODIC=12, RETRY=13;
 // Survives process loss even when Android defers or drops the expedited job.
 static synchronized void backup(Context c,long delay){
  try{
   JobScheduler scheduler=c.getSystemService(JobScheduler.class);
   JobInfo existing=scheduler.getPendingJob(RETRY);
   if(existing!=null && activeJob!=RETRY && existing.getMinLatencyMillis()<=delay)return;
   if(activeJob==RETRY)return;
   JobInfo info=new JobInfo.Builder(RETRY,new ComponentName(c,SendJob.class))
     .setPersisted(true).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
     .setMinimumLatency(delay).setBackoffCriteria(10000L,JobInfo.BACKOFF_POLICY_LINEAR).build();
   if(scheduler.schedule(info)!=JobScheduler.RESULT_SUCCESS)schedule(c);
  }catch(RuntimeException e){schedule(c);}
 }
 private static int submit(Context c,JobScheduler j,ComponentName n,int id,boolean periodic){
  int result=JobScheduler.RESULT_FAILURE;
  String failure="";
  for(boolean persisted:new boolean[]{true,false}){
   try{
    JobInfo.Builder b=new JobInfo.Builder(id,n).setPersisted(persisted);
    // Recovery must also scan while offline; sending itself remains network dependent.
    if(periodic)b.setPeriodic(15*60*1000L);
    else b.setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setMinimumLatency(0);
    result=j.schedule(b.build());
    if(result==JobScheduler.RESULT_SUCCESS){
     failure=persisted?"":"ثبت بدون ماندگاری؛ پس از راه‌اندازی گوشی مجدداً ثبت می‌شود";
     break;
    }
    failure="JobScheduler rejected job";
   }catch(RuntimeException e){failure=e.getClass().getSimpleName();}
  }
  c.getSharedPreferences("settings",0).edit().putString("job_schedule_"+id,result==JobScheduler.RESULT_SUCCESS?"OK "+failure:"FAILED "+failure).putLong("last_schedule",System.currentTimeMillis()).apply();
  return result;
 }
 public static synchronized void schedule(Context c){
  if(!DirectRelay.mode(c)){
   JobScheduler j=c.getSystemService(JobScheduler.class);
   ComponentName n=new ComponentName(c,SendJob.class);
   if(j.getPendingJob(11)==null)j.schedule(new JobInfo.Builder(11,n).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setMinimumLatency(1000).setPersisted(true).build());
   if(j.getPendingJob(12)==null)j.schedule(new JobInfo.Builder(12,n).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setPeriodic(15*60*1000).setPersisted(true).build());
   return;
  }
  JobScheduler j=c.getSystemService(JobScheduler.class);
  ComponentName n=new ComponentName(c,SendJob.class);
  try{
   if(RelayScheduleRules.missing(j.getPendingJob(PERIODIC)!=null,activeJob,PERIODIC))submit(c,j,n,PERIODIC,true);
   if(RelayScheduleRules.missing(j.getPendingJob(IMMEDIATE)!=null,activeJob,IMMEDIATE)&&!running.get())submit(c,j,n,IMMEDIATE,false);
  }catch(RuntimeException e){c.getSharedPreferences("settings",0).edit().putString("job_schedule_error",e.getClass().getSimpleName()).apply();}
 }
 // A live deposit should not wait behind an old job in network backoff.
 static synchronized void urgent(Context c){
  backup(c,10000L);
  if(running.get())return;
  JobScheduler scheduler=c.getSystemService(JobScheduler.class);
  ComponentName service=new ComponentName(c,SendJob.class);
  if(android.os.Build.VERSION.SDK_INT>=31){
   try{
    JobInfo job=new JobInfo.Builder(IMMEDIATE,service)
      .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setExpedited(true).build();
    if(scheduler.schedule(job)==JobScheduler.RESULT_SUCCESS){
     DirectRelay.settings(c).edit().putString("job_schedule_"+IMMEDIATE,"OK فوری")
       .putLong("last_schedule",System.currentTimeMillis()).apply();
     return;
    }
   }catch(RuntimeException ignored){ /* Ordinary job below if quota/API is unavailable. */ }
  }
  submit(c,scheduler,service,IMMEDIATE,false);
 }
 private boolean pendingDirect(){
  if(!DirectRelay.mode(this)||!DirectRelay.ready(this)||!DirectRelay.settings(this).getBoolean("enabled",false))return false;
  try(Store db=new Store(this);Cursor r=db.getReadableDatabase().rawQuery("SELECT 1 FROM queue WHERE target=? AND status IN ('pending','sending') AND received>=? LIMIT 1",new String[]{DirectRelay.TARGET,Long.toString(DirectRelay.settings(this).getLong("direct_since",Long.MAX_VALUE))})){return r.moveToFirst();}
  catch(RuntimeException e){return false;}
 }
 public boolean onStartJob(JobParameters p){
  if(!running.compareAndSet(false,true)){
   if(DirectRelay.mode(this)&&p.getJobId()!=PERIODIC){
    // A simultaneous periodic worker owns the queue. Retry this one-shot with OS backoff.
    new android.os.Handler(getMainLooper()).post(()->jobFinished(p,true));
    return true;
   }
   return false;
  }
  stopped=false;activeJob=p.getJobId();
  getSharedPreferences("settings",0).edit().putLong("last_job_start",System.currentTimeMillis()).apply();
  new Thread(()->{
   try{drain();}
   catch(RuntimeException e){getSharedPreferences("settings",0).edit().putString("last_job_error",e.getClass().getSimpleName()).apply();}
   finally{
    boolean cancelled=stopped;
    activeJob=-1;running.set(false);
    boolean retry=pendingDirect();
    if(!cancelled)jobFinished(p,RelayScheduleRules.retryOneShot(retry,p.getJobId(),PERIODIC));
    if(DirectRelay.mode(this)&&retry&&p.getJobId()==PERIODIC)schedule(this);
    getSharedPreferences("settings",0).edit().putLong("last_job_finish",System.currentTimeMillis()).apply();
   }
  },"relay-queue").start();return true;
 }
 public boolean onStopJob(JobParameters p){if(p.getJobId()==activeJob)stopped=true;return true;}
 private void drain(){
  if(DirectRelay.mode(this)&&pendingDirect())drainDirect(false);
  try{InboxRecovery.scan(this);}
  catch(RuntimeException e){
   getSharedPreferences("settings",0).edit().putString("last_job_error","Inbox: "+e.getClass().getSimpleName()).apply();
  }
  if(DirectRelay.mode(this)){drainDirect(true);return;}
  if(!Vault.has(this))return;
  try(Store db=new Store(this)){
   // A prior process may have died after sending. Never retry those blindly.
   db.getWritableDatabase().execSQL("UPDATE queue SET status='uncertain' WHERE status='sending'");
   for(int i=0;i<20&&!stopped;i++){
    if(!getSharedPreferences("settings",0).getBoolean("auto",false))return;
    long row,peer,mid;String body;
    try(Cursor c=db.getReadableDatabase().rawQuery("SELECT _id,peer,mid,body FROM queue WHERE status='pending' ORDER BY _id LIMIT 1",null)){
     if(!c.moveToFirst())return;row=c.getLong(0);peer=c.getLong(1);mid=c.getLong(2);body=c.getString(3);
    }
    if(peer<=0||mid<=0)return;
    ContentValues v=new ContentValues();v.put("status","sending");
    if(db.getWritableDatabase().update("queue",v,"_id=? AND status='pending'",new String[]{""+row})!=1)continue;
    String status="uncertain", error="";
    try{new BaleApi(this).send(peer,mid,body);status="sent";}
    catch(Exception e){error=e instanceof BaleApi.RpcError?e.getMessage():"پاسخ ارسال دریافت نشد؛ قبل از تکرار، بله را بررسی کنید";}
    v=new ContentValues();v.put("status",status);v.put("error",error);db.getWritableDatabase().update("queue",v,"_id=?",new String[]{""+row});
    if(!status.equals("sent"))return;
   }
  }
 }

 private void drainDirect(boolean report){
  android.content.SharedPreferences p=DirectRelay.settings(this);
  if(!DirectRelay.paired(this)||!p.getBoolean("enabled",false))return;
  // A telemetry outage must not delay or prevent delivery of queued deposits.
  if(!DirectRelay.ready(this)){
   try{DirectRelay.heartbeat(this);LinkAlerts.report(this,true);}catch(Exception e){LinkAlerts.report(this,false);p.edit().putString("direct_error",DirectRelay.failure(e)).apply();}
   return;
  }
  synchronized(delivery){
   sendRows(this,20,()->stopped);
  }
  if(report&&!stopped&&DirectRelay.ready(this)){
   try{DirectRelay.heartbeat(this);LinkAlerts.report(this,true);}catch(Exception ignored){LinkAlerts.report(this,false);}
  }
 }

 // Only one writer may recover "sending" rows. Never hold this lock for a heartbeat.
 private static final Object delivery=new Object();
 static void pushNow(Context context){
  synchronized(delivery){
   sendRows(context,1,()->false);
  }
 }
 private static void sendRows(Context context,int limit,java.util.function.BooleanSupplier cancelled){
  android.content.SharedPreferences p=DirectRelay.settings(context);
  if(!DirectRelay.ready(context)||!p.getBoolean("enabled",false))return;
  try(Store db=new Store(context)){
   // HTTP retries use the same event id; the server acknowledges duplicates without re-inserting.
   db.getWritableDatabase().execSQL("UPDATE queue SET status='pending' WHERE target=? AND status='sending'",new Object[]{DirectRelay.TARGET});
   db.getWritableDatabase().execSQL("UPDATE queue SET status='awaiting_connection' WHERE target=? AND status='pending' AND received<?",new Object[]{DirectRelay.TARGET,p.getLong("direct_since",Long.MAX_VALUE)});
   for(int i=0;i<limit&&!cancelled.getAsBoolean()&&DirectRelay.ready(context)&&p.getBoolean("enabled",false);i++){
    long row,received,observed,queued,first;int failures,tries;boolean broadcast;String id,sender,body;
    try(Cursor c=db.getReadableDatabase().rawQuery("SELECT _id,fingerprint,sender,body,received,attempts,observed,queued,first_try,tries,broadcast FROM queue WHERE target=? AND status='pending' AND retry_at<=? ORDER BY (tries=0) DESC,broadcast DESC,_id LIMIT 1",new String[]{DirectRelay.TARGET,Long.toString(System.currentTimeMillis())})){
     if(!c.moveToFirst())break;row=c.getLong(0);id=c.getString(1);sender=c.getString(2);body=c.getString(3);received=c.getLong(4);failures=c.getInt(5);
     observed=c.getLong(6);queued=c.getLong(7);first=c.getLong(8);tries=c.getInt(9)+1;broadcast=c.getInt(10)!=0;
    }
    ContentValues v=new ContentValues();v.put("status","sending");
    if(first==0)first=System.currentTimeMillis();
    v.put("first_try",first);v.put("tries",tries);
    if(db.getWritableDatabase().update("queue",v,"_id=? AND status='pending'",new String[]{""+row})!=1)continue;
    String status="pending",error="";
    try{String ack=DirectRelay.send(context,id,sender,body,received,observed,queued,first,tries,broadcast);status="sent";error=ack;}
    catch(Exception e){
     error=DirectRelay.failure(e);p.edit().putString("direct_error",error).apply();
     if(e instanceof DirectRelay.Failure){int code=((DirectRelay.Failure)e).http;
      if(code==400||code==409||code==413||code==415||code==422)status="rejected";
      if(code==401)p.edit().putBoolean("direct_tested",false).putBoolean("direct_auto",false).apply();
     }
    }
    v=new ContentValues();
    v.put("status",status);
    v.put("error",error);
    if(!status.equals("sent"))v.put("last_failure",error);
    if(status.equals("pending")){
     v.put("attempts",failures+1);
     long delay=RelayScheduleRules.retryDelay(failures+1);
     v.put("retry_at",System.currentTimeMillis()+delay);
     backup(context,delay);
    }else if(status.equals("sent")){
     p.edit().putLong("last_direct_sent",System.currentTimeMillis()).remove("direct_error").apply();
    }
    db.getWritableDatabase().update("queue",v,"_id=? AND status='sending'",new String[]{""+row});
   }
  }
 }
}
