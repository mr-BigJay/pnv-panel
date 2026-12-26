package ir.jay.bankrelay;

import android.content.Context;
import android.content.SharedPreferences;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;
import org.json.JSONObject;
import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.security.KeyStore;
import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;
import javax.net.ssl.HttpsURLConnection;

/** Direct variant only: no Bale login, no redirects and no cleartext transport. */
public final class DirectRelay {
    public static final String TARGET="panel-direct-v1";
    public static final String ENDPOINT="https://panel.ticketin.ir/sms-direct-ingest.php";
    public static boolean mode(Context c){return c.getPackageName().endsWith(".direct");}
    public static SharedPreferences settings(Context c){return c.getSharedPreferences("settings",0);}
    private static SharedPreferences vault(Context c){return c.getSharedPreferences("direct_vault",0);}
    private static SecretKey aes() throws Exception{
        KeyStore ks=KeyStore.getInstance("AndroidKeyStore");ks.load(null);
        if(!ks.containsAlias("direct-sms-key")){
            KeyGenerator g=KeyGenerator.getInstance("AES","AndroidKeyStore");
            g.init(new KeyGenParameterSpec.Builder("direct-sms-key",KeyProperties.PURPOSE_ENCRYPT|KeyProperties.PURPOSE_DECRYPT)
              .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).build());g.generateKey();
        }
        return (SecretKey)ks.getKey("direct-sms-key",null);
    }
    public static boolean paired(Context c){return vault(c).contains("cipher");}
    public static boolean ready(Context c){return paired(c)&&settings(c).getBoolean("direct_tested",false)&&settings(c).getBoolean("direct_auto",false);}
    public static void pair(Context c,String key) throws Exception{
        if(!key.matches("[a-f0-9]{64}"))throw new Failure(0,"کلید اتصال معتبر نیست");
        settings(c).edit().putBoolean("direct_auto",false).putBoolean("direct_tested",false).putLong("direct_since",System.currentTimeMillis()).commit();
        Cipher x=Cipher.getInstance("AES/GCM/NoPadding");x.init(Cipher.ENCRYPT_MODE,aes());
        if(!vault(c).edit().putString("iv",Base64.encodeToString(x.getIV(),Base64.NO_WRAP))
          .putString("cipher",Base64.encodeToString(x.doFinal(key.getBytes(StandardCharsets.UTF_8)),Base64.NO_WRAP)).commit())throw new Failure(0,"ذخیره کلید ناموفق بود");
        // Never replay previously queued deposits after pairing/re-pairing.
        try(Store db=new Store(c)){db.getWritableDatabase().execSQL("UPDATE queue SET status='awaiting_connection' WHERE target=? AND status IN ('pending','sending')",new Object[]{TARGET});}
    }
    private static String key(Context c)throws Exception{
        SharedPreferences p=vault(c);if(!paired(c))throw new Failure(401,"ابتدا کلید پنل را وارد کنید");
        Cipher x=Cipher.getInstance("AES/GCM/NoPadding");x.init(Cipher.DECRYPT_MODE,aes(),new GCMParameterSpec(128,Base64.decode(p.getString("iv",""),Base64.NO_WRAP)));
        return new String(x.doFinal(Base64.decode(p.getString("cipher",""),Base64.NO_WRAP)),StandardCharsets.UTF_8);
    }
    public static final class Failure extends Exception{
        public final int http;
        public Failure(int http,String message){super(message);this.http=http;}
    }
    private static JSONObject request(Context c,JSONObject body)throws Exception{
        HttpsURLConnection h=(HttpsURLConnection)new URL(ENDPOINT).openConnection();
        h.setInstanceFollowRedirects(false);h.setConnectTimeout(10000);h.setReadTimeout("heartbeat".equals(body.optString("type"))?8000:90000);
        h.setRequestMethod("POST");h.setDoOutput(true);h.setRequestProperty("Content-Type","application/json; charset=utf-8");
        h.setRequestProperty("X-PNV-SMS-Key",key(c));h.setRequestProperty("Cache-Control","no-store");
        try{
            byte[] data=body.toString().getBytes(StandardCharsets.UTF_8);h.setFixedLengthStreamingMode(data.length);
            try(java.io.OutputStream out=h.getOutputStream()){out.write(data);}
            int code=h.getResponseCode();
            if(code!=200){
                String why="";
                try(InputStream in=h.getErrorStream();ByteArrayOutputStream out=new ByteArrayOutputStream()){
                    if(in!=null){byte[] b=new byte[512];int n;while((n=in.read(b))!=-1&&out.size()+n<=4096)out.write(b,0,n);why=new JSONObject(out.toString("UTF-8")).optString("error");}
                }catch(Exception ignored){}
                if(code==401){
                    String msg="کلید اتصال رد شد؛ از داشبورد کلید جدید بگیرید و در اتصال مستقیم تست کنید.";
                    if("connection_key_missing_or_invalid".equals(why))msg="کلید به API نرسید یا قالب آن نامعتبر است؛ کلید و مسیر HTTPS را بررسی کنید.";
                    else if(!"connection_key_not_paired".equals(why)&&!"unauthorized".equals(why))msg="HTTP 401 از مسیر پنل؛ پاسخ API تأیید نشد. تنظیمات وب‌سرور و کلید بررسی شود.";
                    settings(c).edit().putBoolean("direct_tested",false).putString("direct_error",msg).apply();
                    throw new Failure(code,msg);
                }
                if(code==422){
                    if("bank_register".equals(body.optString("type"))){
                        String msg="اطلاعات بانک معتبر نیست؛ چهار مشخصه را بررسی کنید.";
                        if("bank_destination_conflict".equals(why)||"duplicate_bank_destination".equals(why))msg="شماره حساب یا کارت با بانک ثبت‌شده دیگری تداخل دارد.";
                        if("bank_limit".equals(why))msg="ظرفیت ثبت بانک در پنل تکمیل شده است.";
                        throw new Failure(code,msg);
                    }
                    throw new Failure(code,"پیام رد شد؛ متن کامل واریز یا زمان پیام را بررسی کنید.");
                }
                throw new Failure(code,"پاسخ پنل: HTTP "+code);
            }
            try(InputStream in=h.getInputStream();ByteArrayOutputStream out=new ByteArrayOutputStream()){
                byte[] b=new byte[1024];int n;while((n=in.read(b))!=-1){if(out.size()+n>131072)throw new Failure(0,"پاسخ نامعتبر پنل");out.write(b,0,n);}
                JSONObject reply=new JSONObject(out.toString("UTF-8"));
                if(!reply.optBoolean("ok")||!"review_only".equals(reply.optString("mode")))throw new Failure(0,"پاسخ پنل تأیید نشد");
                settings(c).edit().putLong("direct_last_contact",System.currentTimeMillis()).remove("direct_error").apply();
                return reply;
            }
        }finally{h.disconnect();}
    }
    public static JSONObject registerBank(Context c,String name,String sender,String account,String card,String id)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","bank_register").put("name",name).put("sender",sender).put("account",account).put("card",card).put("bank_id",id));
        JSONObject b=r.optJSONObject("bank");
        if(!"bank_registered".equals(r.optString("status"))||b==null||b.optString("id").isEmpty()||!account.equals(b.optString("account"))||!card.equals(b.optString("card"))||!sender.equals(b.optString("sender"))||!b.optBoolean("manual")||!b.optBoolean("auto"))throw new Failure(0,"ثبت بانک در پنل تأیید نشد");
        return b;
    }
    public static org.json.JSONArray listBanks(Context c)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","bank_list"));
        org.json.JSONArray banks=r.optJSONArray("banks");
        if(!"banks_list".equals(r.optString("status"))||banks==null)throw new Failure(0,"فهرست بانک‌های پنل دریافت نشد");
        return banks;
    }
    public static void test(Context c)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","test"));
        if(!"test_ok".equals(r.optString("status")))throw new Failure(0,"نتیجه تست نامعتبر");
        settings(c).edit().putBoolean("direct_tested",true).putLong("direct_last_test",System.currentTimeMillis()).commit();
    }
    public static void heartbeat(Context c)throws Exception{
        JSONObject payload=new JSONObject().put("type","heartbeat");
        try(Store db=new Store(c);android.database.Cursor rows=db.getReadableDatabase().rawQuery(
                "SELECT COUNT(CASE WHEN status IN ('pending','sending') THEN 1 END),COUNT(CASE WHEN status='rejected' THEN 1 END),MIN(CASE WHEN status IN ('pending','sending') THEN received END) FROM queue WHERE target=? AND received>=?",
                new String[]{TARGET,Long.toString(settings(c).getLong("direct_since",Long.MAX_VALUE))})){
            if(rows.moveToFirst()){
                android.os.BatteryManager battery=c.getSystemService(android.os.BatteryManager.class);
                payload.put("health",new JSONObject()
                    .put("pending",rows.getInt(0)).put("rejected",rows.getInt(1))
                    .put("oldest",rows.getLong(2)/1000)
                    .put("recovery",settings(c).getBoolean("recovery",false))
                    .put("auto",ready(c))
                    .put("last_sent",settings(c).getLong("last_direct_sent",0)/1000)
                    .put("last_scan",settings(c).getLong("inbox_success",0)/1000)
                    .put("battery",battery==null?-1:battery.getIntProperty(android.os.BatteryManager.BATTERY_PROPERTY_CAPACITY))
                    .put("version",c.getPackageManager().getPackageInfo(c.getPackageName(),0).versionName));
            }
        }catch(Exception ignored){ /* Telemetry must not block delivery. */ }
        JSONObject r=request(c,payload);
        if(!"online".equals(r.optString("status")))throw new Failure(0,"نتیجه اتصال نامعتبر");
    }
    public static String send(Context c,String id,String sender,String body,long millis,long observed,long queued,long first,int tries,boolean broadcast)throws Exception{
        JSONObject timing=new JSONObject().put("via",broadcast?"broadcast":"inbox").put("received_ms",observed)
            .put("queued_ms",queued).put("first_try_ms",first).put("attempts",tries);
        JSONObject r=request(c,new JSONObject().put("delivery",timing).put("type","sms").put("event_id",id).put("sender",sender).put("body",body).put("received_at",millis/1000));
        String status=r.optString("status");
        if(!id.equals(r.optString("event_id"))||(!"received".equals(status)&&!"duplicate".equals(status)))throw new Failure(0,"تأیید ثبت پیام دریافت نشد");
        JSONObject execution=r.optJSONObject("execution");
        if(execution==null)return "پیام در صندوق ثبت شد؛ نتیجه پرداخت را در پنل بررسی کنید.";
        String result=execution.optString("result","review");
        return "confirmed".equals(result)?successTitle(execution.optJSONObject("order")):paymentMessage(result);
    }
    public static JSONObject feed(Context c,String view,int page)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","feed").put("view",view).put("page",page));
        if(!"feed".equals(r.optString("status"))||!view.equals(r.optString("view"))||r.optInt("page")!=page||r.optJSONArray("items")==null)throw new Failure(0,"پاسخ صندوق معتبر نیست؛ نسخه پنل را بررسی کنید");
        return r;
    }
    public static String manual(Context c,String body)throws Exception{
        body=body.trim();
        if(body.isEmpty()||body.getBytes(StandardCharsets.UTF_8).length>6000)throw new Failure(0,"متن واریز خالی یا بیش از حد طولانی است");
        if(!DepositFilter.isDeposit(body,"واریز,بستانکار"))throw new Failure(0,"فقط متن اعلان واریز مجاز است");
        byte[] digest=java.security.MessageDigest.getInstance("SHA-256").digest(("manual_verified\n"+body).getBytes(StandardCharsets.UTF_8));
        StringBuilder id=new StringBuilder();for(byte b:digest)id.append(String.format(java.util.Locale.ROOT,"%02x",b&255));
        JSONObject r=request(c,new JSONObject().put("type","manual_verified").put("bank_verified",true).put("event_id",id.toString()).put("body",body));
        String status=r.optString("status");
        if(!id.toString().equals(r.optString("event_id"))||(!"received".equals(status)&&!"duplicate".equals(status)))throw new Failure(0,"ثبت دستی تأیید نشد");
        JSONObject execution=r.optJSONObject("execution");
        if(execution==null)return "review";
        return execution.optString("result","review");
    }
    static String successTitle(JSONObject o){
        if(o!=null){
            if("خرید".equals(o.optString("type")))return "واریز تایید شد و اشتراک ساخته شد";
            if("تمدید".equals(o.optString("type"))){
                if("reserved".equals(o.optString("renew_outcome")))return "واریز تایید شد و پلن در صف رزرو قرار گرفت";
                if("renewed".equals(o.optString("renew_outcome")))return "واریز تایید شد و اشتراک تمدید شد";
            }
        }
        return "واریز تایید شد؛ جزئیات تحویل را در پنل ببینید";
    }
    public static String paymentMessage(String result){
        switch(result){
            case "confirmed":return "واریز تأیید شد؛ وضعیت فعال‌سازی یا رزرو را در پنل ببینید.";
            case "already_confirmed":return "پرداخت این سفارش قبلا تایید شده است.";
            case "processing":case "previously_received":return "واریز ثبت شده؛ وضعیت عملیات را در پنل بررسی کنید.";
            case "provision_failed":return "واریز ثبت شد؛ فعال‌سازی اشتراک ناموفق بود. دوباره پرداخت نکنید.";
            case "payment_disabled":return "پردازش مالی مستقیم در تنظیمات داشبورد فعال نیست.";
            case "clock_pending":return "اختلاف جزئی ساعت بانک شناسایی شد. واریز در انتظار بررسی مجدد خودکار است. ارسال مجدد لازم نیست.";
            case "clock_review":return "زمان واریز بانک با زمان دریافت پیامک سازگار نیست یا شرایط بررسی تغییر کرده است. واریز را دستی بررسی کنید.";
            case "bank_format_or_account":return "فرمت پیامک یا حساب مقصد با تنظیمات پردازش مطابقت ندارد.";
            case "payment_outside_window":return "تاریخ واقعی واریز خارج از بازه مجاز است.";
            case "unmatched_payment":return "سفارش باز با مبلغ، کارت و زمان سازگار پیدا نشد.";
            case "ambiguous_payment":return "تطبیق مبهم است؛ برای جلوگیری از تأیید اشتباه بررسی دستی لازم است.";
            case "order_binding_failed":return "تطبیق سفارش و رکورد پرداخت معتبر نیست؛ بررسی مدیر لازم است.";
            case "previous_attempt":return "قبلاً تلاش شده یا نتیجه قطعی نیست؛ عملیات خودکار تکرار نشد.";
            case "orders_unavailable":return "فهرست سفارش‌ها در دسترس نیست.";
            case "payment_ledger_full":return "ظرفیت ثبت عملیات پر است؛ مدیر بررسی کند.";
            default:return "پیام ثبت شد؛ هنوز تأیید مالی انجام نشده است.";
        }
    }
    public static String failure(Exception e){
        if(e instanceof Failure)return e.getMessage();
        if(e instanceof java.net.UnknownHostException)return "خطای DNS پنل";
        if(e instanceof javax.net.ssl.SSLException)return "خطای TLS پنل";
        if(e instanceof java.net.SocketTimeoutException)return "مهلت پاسخ پنل تمام شد؛ ارسال با همان شناسه تکرار می‌شود";
        return "ارتباط پنل تأیید نشد ("+e.getClass().getSimpleName()+")";
    }
}
