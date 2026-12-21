package ir.jay.bankrelay;

import android.content.*;
import android.database.sqlite.*;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;

public class Store extends SQLiteOpenHelper {
    private final Context context;
    public Store(Context c) { super(c, "relay.db", null, 7); context=c.getApplicationContext(); }
    private void diagnosticSchema(SQLiteDatabase d){
        d.execSQL("CREATE TABLE IF NOT EXISTS diagnostics (_id INTEGER PRIMARY KEY, at INTEGER NOT NULL, sender TEXT NOT NULL, detail TEXT NOT NULL)");
        d.execSQL("CREATE TABLE IF NOT EXISTS inbox_seen (_id INTEGER PRIMARY KEY)");
    }
    public void onCreate(SQLiteDatabase d) {
        diagnosticSchema(d);
        d.execSQL("CREATE TABLE banks (_id INTEGER PRIMARY KEY, name TEXT NOT NULL, card TEXT NOT NULL, sender TEXT NOT NULL, sub INTEGER NOT NULL, keywords TEXT NOT NULL, account TEXT NOT NULL DEFAULT '', panel_id TEXT NOT NULL DEFAULT '')");
        d.execSQL("CREATE TABLE queue (_id INTEGER PRIMARY KEY, fingerprint TEXT UNIQUE NOT NULL, bank TEXT NOT NULL, body TEXT NOT NULL, received INTEGER NOT NULL, target TEXT NOT NULL, status TEXT NOT NULL, peer INTEGER NOT NULL DEFAULT 0, mid INTEGER NOT NULL DEFAULT 0, error TEXT NOT NULL DEFAULT '', sender TEXT NOT NULL DEFAULT '', attempts INTEGER NOT NULL DEFAULT 0, retry_at INTEGER NOT NULL DEFAULT 0)");
        deliverySchema(d);
    }
    private void deliverySchema(SQLiteDatabase d){
        for(String name:new String[]{"observed","queued","first_try","tries","broadcast"})
            d.execSQL("ALTER TABLE queue ADD COLUMN "+name+" INTEGER NOT NULL DEFAULT 0");
        d.execSQL("ALTER TABLE queue ADD COLUMN last_failure TEXT NOT NULL DEFAULT ''");
    }
    public void onUpgrade(SQLiteDatabase d,int a,int b) {
        if(a<7)deliverySchema(d);
        if(a<6){
            d.execSQL("ALTER TABLE queue ADD COLUMN attempts INTEGER NOT NULL DEFAULT 0");
            d.execSQL("ALTER TABLE queue ADD COLUMN retry_at INTEGER NOT NULL DEFAULT 0");
        }
        diagnosticSchema(d); if(a<2){d.execSQL("ALTER TABLE queue ADD COLUMN peer INTEGER NOT NULL DEFAULT 0");d.execSQL("ALTER TABLE queue ADD COLUMN mid INTEGER NOT NULL DEFAULT 0");d.execSQL("ALTER TABLE queue ADD COLUMN error TEXT NOT NULL DEFAULT ''");} if(a<4)d.execSQL("ALTER TABLE queue ADD COLUMN sender TEXT NOT NULL DEFAULT ''"); if(a<5){d.execSQL("ALTER TABLE banks ADD COLUMN account TEXT NOT NULL DEFAULT ''");d.execSQL("ALTER TABLE banks ADD COLUMN panel_id TEXT NOT NULL DEFAULT ''");} }
    // Import bank metadata only; never import or replay financial messages.
    public void syncBank(org.json.JSONObject bank,long preferredId)throws Exception{
        String id=bank.getString("id"), name=bank.getString("name"), sender=bank.getString("sender"), account=bank.getString("account"), card=bank.getString("card");
        if(id.isEmpty()||name.trim().isEmpty()||sender.isEmpty()||!account.matches("[0-9]{6,24}")||!card.matches("[0-9]{16}"))throw new IllegalArgumentException("Invalid bank response");
        SQLiteDatabase d=getWritableDatabase();d.beginTransaction();
        try{
            long local=preferredId;
            try(android.database.Cursor r=d.rawQuery("SELECT _id FROM banks WHERE panel_id=? OR (account=? AND card=?) OR (panel_id='' AND account='' AND card=? AND sender=?) ORDER BY CASE WHEN panel_id=? THEN 0 ELSE 1 END,_id LIMIT 1",new String[]{id,account,card,card,sender,id})){
                if(r.moveToFirst()&&local<0)local=r.getLong(0);
            }
            ContentValues v=new ContentValues();v.put("name",name);v.put("sender",sender);v.put("account",account);v.put("card",card);v.put("panel_id",id);
            if(local<0){v.put("keywords","واریز,بستانکار");v.put("sub",-1);d.insertOrThrow("banks",null,v);}
            else if(d.update("banks",v,"_id=?",new String[]{Long.toString(local)})!=1)throw new IllegalStateException("Bank no longer exists");
            d.setTransactionSuccessful();
        }finally{d.endTransaction();}
    }
    public void diagnostic(String sender, String detail){
        ContentValues v=new ContentValues();v.put("at",System.currentTimeMillis());v.put("sender",sender==null?"?":sender);v.put("detail",detail);
        SQLiteDatabase d=getWritableDatabase();d.insertOrThrow("diagnostics",null,v);
        d.execSQL("DELETE FROM diagnostics WHERE _id NOT IN (SELECT _id FROM diagnostics ORDER BY _id DESC LIMIT 200)");
    }
    public boolean enqueue(String bank, String sender, String body, long time, int sub, String target,long observed,boolean broadcast) {
        SQLiteDatabase d=getWritableDatabase();d.beginTransaction();
        try {
            // SMS broadcast and inbox may use slightly different receive timestamps.
            if(!DirectRelay.mode(context))try(android.database.Cursor c=d.rawQuery("SELECT _id FROM queue WHERE bank=? AND body=? AND received BETWEEN ? AND ? LIMIT 1",
                new String[]{bank,body,Long.toString(time-120000),Long.toString(time+120000)})){
                if(c.moveToFirst()){d.setTransactionSuccessful();return false;}
            }
            MessageDigest md = MessageDigest.getInstance("SHA-256");
            String key = sender + "\n" + time + "\n" + sub + "\n" + body;
            StringBuilder hash = new StringBuilder();
            for (byte b : md.digest(key.getBytes(StandardCharsets.UTF_8))) hash.append(String.format("%02x", b & 255));
            ContentValues v = new ContentValues();
            v.put("fingerprint", hash.toString()); v.put("bank", bank); v.put("body", body);
            v.put("received", time); v.put("target", target); v.put("sender",sender); SharedPreferences prefs=context.getSharedPreferences("settings",0);
            long peer=prefs.getLong("peer",0);
            boolean ready=DirectRelay.mode(context)?DirectRelay.TARGET.equals(target)&&DirectRelay.ready(context)&&time>=prefs.getLong("direct_since",Long.MAX_VALUE):prefs.getBoolean("auto",false)&&peer>0&&target.equals(prefs.getString("verified_target",""));
            v.put("status", ready?"pending":"awaiting_connection");v.put("peer",ready?peer:0);
            v.put("mid", new java.security.SecureRandom().nextLong() & Long.MAX_VALUE);
            v.put("observed",observed);v.put("queued",System.currentTimeMillis());v.put("broadcast",broadcast?1:0);
            long row=d.insertWithOnConflict("queue", null, v, SQLiteDatabase.CONFLICT_IGNORE);
            if(row==-1){
                try(android.database.Cursor c=d.rawQuery("SELECT 1 FROM queue WHERE fingerprint=? LIMIT 1",new String[]{hash.toString()})){
                    if(!c.moveToFirst())throw new android.database.sqlite.SQLiteException("Queue insert failed");
                }
            }
            d.setTransactionSuccessful();return row!=-1;
        } catch (java.security.NoSuchAlgorithmException e) { throw new IllegalStateException(e); }
        finally {d.endTransaction();}
    }
}
