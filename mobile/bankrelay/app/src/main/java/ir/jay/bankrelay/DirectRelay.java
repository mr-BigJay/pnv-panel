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
        h.setInstanceFollowRedirects(false);h.setConnectTimeout(10000);h.setReadTimeout(15000);
        h.setRequestMethod("POST");h.setDoOutput(true);h.setRequestProperty("Content-Type","application/json; charset=utf-8");
        h.setRequestProperty("X-PNV-SMS-Key",key(c));h.setRequestProperty("Cache-Control","no-store");
        try{
            byte[] data=body.toString().getBytes(StandardCharsets.UTF_8);h.setFixedLengthStreamingMode(data.length);
            try(java.io.OutputStream out=h.getOutputStream()){out.write(data);}
            int code=h.getResponseCode();
            if(code!=200)throw new Failure(code,"پاسخ پنل: HTTP "+code);
            try(InputStream in=h.getInputStream();ByteArrayOutputStream out=new ByteArrayOutputStream()){
                byte[] b=new byte[1024];int n;while((n=in.read(b))!=-1){if(out.size()+n>131072)throw new Failure(0,"پاسخ نامعتبر پنل");out.write(b,0,n);}
                JSONObject reply=new JSONObject(out.toString("UTF-8"));
                if(!reply.optBoolean("ok")||!"review_only".equals(reply.optString("mode")))throw new Failure(0,"پاسخ پنل تأیید نشد");
                settings(c).edit().putLong("direct_last_contact",System.currentTimeMillis()).remove("direct_error").apply();
                return reply;
            }
        }finally{h.disconnect();}
    }
    public static void test(Context c)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","test"));
        if(!"test_ok".equals(r.optString("status")))throw new Failure(0,"نتیجه تست نامعتبر");
        settings(c).edit().putBoolean("direct_tested",true).putLong("direct_last_test",System.currentTimeMillis()).commit();
    }
    public static void heartbeat(Context c)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","heartbeat"));
        if(!"online".equals(r.optString("status")))throw new Failure(0,"نتیجه اتصال نامعتبر");
    }
    public static String send(Context c,String id,String sender,String body,long millis)throws Exception{
        JSONObject r=request(c,new JSONObject().put("type","sms").put("event_id",id).put("sender",sender).put("body",body).put("received_at",millis/1000));
        String status=r.optString("status");
        if(!id.equals(r.optString("event_id"))||(!"received".equals(status)&&!"duplicate".equals(status)))throw new Failure(0,"تأیید ثبت پیام دریافت نشد");
        return status;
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
        byte[] digest=java.security.MessageDigest.getInstance("SHA-256").digest(("manual\n"+body).getBytes(StandardCharsets.UTF_8));
        StringBuilder id=new StringBuilder();for(byte b:digest)id.append(String.format(java.util.Locale.ROOT,"%02x",b&255));
        JSONObject r=request(c,new JSONObject().put("type","manual").put("event_id",id.toString()).put("body",body));
        String status=r.optString("status");
        if(!id.toString().equals(r.optString("event_id"))||(!"received".equals(status)&&!"duplicate".equals(status)))throw new Failure(0,"ثبت دستی تأیید نشد");
        return status;
    }
    public static String failure(Exception e){
        if(e instanceof Failure)return e.getMessage();
        if(e instanceof java.net.UnknownHostException)return "خطای DNS پنل";
        if(e instanceof javax.net.ssl.SSLException)return "خطای TLS پنل";
        if(e instanceof java.net.SocketTimeoutException)return "مهلت پاسخ پنل تمام شد؛ ارسال با همان شناسه تکرار می‌شود";
        return "ارتباط پنل تأیید نشد ("+e.getClass().getSimpleName()+")";
    }
}
