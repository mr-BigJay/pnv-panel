package ir.jay.bankrelay;

import android.Manifest;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.database.Cursor;
import android.os.Bundle;
import android.telephony.*;
import android.view.*;
import android.widget.*;
import java.util.*;

public class MainActivity extends Activity {
    private LinearLayout page;
    private SharedPreferences prefs;
    @Override public void onCreate(Bundle b) {
        super.onCreate(b); prefs = getSharedPreferences("settings", 0); home();
        if(prefs.getBoolean("enabled",false))SendJob.schedule(this);
    }
    @Override protected void onResume(){
        super.onResume();
        if(DirectRelay.mode(this)&&prefs!=null&&prefs.getBoolean("enabled",false))SendJob.schedule(this);
    }
    private void screen(String title) {
        ScrollView scroll = new ScrollView(this);
        page = new LinearLayout(this); page.setOrientation(LinearLayout.VERTICAL);
        page.setPadding(28, 48, 28, 32); page.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        scroll.addView(page); setContentView(scroll);
        label(title, 25);
    }
    private void label(String s, int size) { TextView t = new TextView(this); t.setText(s); t.setTextSize(size); t.setPadding(0,16,0,16); page.addView(t); }
    private void button(String title, Runnable run) { Button b = new Button(this); b.setText(title); b.setOnClickListener(v -> run.run()); page.addView(b); }
    private EditText field(String title, String value) {
        label(title, 14); EditText e = new EditText(this); e.setText(value); e.setSingleLine(true); page.addView(e); return e;
    }
    private void toast(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }
    private void home() {
        screen("پیام‌رسان واریز");
        label(DirectRelay.mode(this)?"نسخه ۰٫۹٫۳ Direct — ثبت و همگام‌سازی بانک‌ها\nبدون نیاز به حساب بله":"نسخه آزمایشی ۰٫۴ — پیامک به بله\nابتدا ورود و پیام آزمایشی را انجام دهید.", 16);
        Switch active = new Switch(this); active.setText("دریافت پیامک بانک‌های ثبت‌شده");
        active.setChecked(prefs.getBoolean("enabled",false)); page.addView(active);
        active.setOnCheckedChangeListener((v,on) -> {
            if (on && checkSelfPermission(Manifest.permission.RECEIVE_SMS) != PackageManager.PERMISSION_GRANTED) {
                active.setChecked(false);
                requestPermissions(new String[]{Manifest.permission.RECEIVE_SMS, Manifest.permission.READ_PHONE_STATE}, 10);
                toast("پس از دادن مجوز، دریافت را روشن کنید."); return;
            }
            prefs.edit().putBoolean("enabled",on).putLong("recovery_since",System.currentTimeMillis()).commit();
            if(on)SendJob.schedule(this);
        });
        button("افزودن بانک", () -> bank(-1));
        button("بانک‌های من", this::banks);
        if(DirectRelay.mode(this)){button("بازوی واریزها و تأییدها",()->startActivity(new Intent(this,DepositConversationActivity.class)));button("اتصال مستقیم به پنل",this::directConnection);}else button("مقصد بله", this::connection);
        button("صف پیام‌ها", this::queue);
        button("عیب‌یابی کامل (Diagnose)", this::diagnose);
        button("گزارش دریافت و تنظیمات پیامک", this::diagnostics);
        label("فقط پیامک‌های جدید با فرستندهٔ مطابق و عبارت واریز وارد صف می‌شوند. رمز ورود و برداشت کنار گذاشته می‌شوند. اطلاعات بانک برای تطبیق مقصد با سفارش‌های پنل استفاده می‌شود.",14);
    }
    private void banks() {
        screen("بانک‌های من"); button("بازگشت",this::home);
        if(DirectRelay.mode(this)){
            button("افزودن بانک",()->bank(-1));
            button("دریافت بانک‌ها از پنل",()->network(()->{
                org.json.JSONArray items=DirectRelay.listBanks(this);
                try(Store db=new Store(this)){for(int i=0;i<items.length();i++)db.syncBank(items.getJSONObject(i),-1);}
                return "بانک‌های پنل دریافت شدند: "+items.length()+" مورد";
            },this::banks));
        }
        try (Store db = new Store(this); Cursor c = db.getReadableDatabase().rawQuery("SELECT _id,name,card,sender,panel_id FROM banks ORDER BY _id DESC", null)) {
            while(c.moveToNext()) {
                long id = c.getLong(0); String card = c.getString(2);
                String last = card.length()>4 ? card.substring(card.length()-4) : card;
                button(c.getString(1) + " • " + last + " • " + c.getString(3)+(DirectRelay.mode(this)?(c.getString(4).isEmpty()?" • نیازمند ثبت در پنل":" • ثبت‌شده در پنل"):""), () -> bank(id));
            }
        }
    }
    private void directBank(long id){
        String name="",sender="",account="",card="",panelId="";
        if(id>=0)try(Store db=new Store(this); Cursor r=db.getReadableDatabase().rawQuery("SELECT name,sender,account,card,panel_id FROM banks WHERE _id=?",new String[]{Long.toString(id)})){
            if(r.moveToFirst()){name=r.getString(0);sender=r.getString(1);account=r.getString(2);card=r.getString(3);panelId=r.getString(4);}
        }
        screen(id<0?"افزودن بانک":"ویرایش بانک");
        label("اطلاعات را یک بار وارد کنید. ثبت بانک در پنل و فعال شدن بررسی واریزهای معتبر آن به صورت خودکار انجام می‌شود.",14);
        EditText n=field("نام بانک",name), se=field("نام یا شماره فرستنده",sender), ac=field("شماره حساب",account), ca=field("شماره کارت",card);
        ac.setInputType(android.text.InputType.TYPE_CLASS_NUMBER);ca.setInputType(android.text.InputType.TYPE_CLASS_NUMBER);
        final String registered=panelId;
        if(!registered.isEmpty()){ac.setEnabled(false);ca.setEnabled(false);}
        button("ثبت بانک و همگام‌سازی با پنل",()->{
            final String nn=n.getText().toString().trim(),ss=DepositFilter.sender(se.getText().toString()),aa=DepositFilter.normalize(ac.getText().toString()).replaceAll("[\\s-]",""),cc=DepositFilter.normalize(ca.getText().toString()).replaceAll("[\\s-]","");
            if(nn.isEmpty()||ss.isEmpty()||!aa.matches("[0-9]{6,24}")||!cc.matches("[0-9]{16}")){toast("نام، فرستنده، شماره حساب و شماره کارت ۱۶ رقمی را کامل کنید.");return;}
            network(()->{
                org.json.JSONObject b=DirectRelay.registerBank(this,nn,ss,aa,cc,registered);
                try(Store db=new Store(this)){db.syncBank(b,id);}
                SendJob.schedule(this);
                return "بانک در پنل ثبت شد و در گوشی ذخیره شد. واریزهای جدید و معتبر بررسی می‌شوند.";
            },this::banks);
        });
        if(id>=0)button("حذف از گوشی",()->new AlertDialog.Builder(this).setMessage("بانک فقط از گوشی حذف می‌شود. برای توقف پردازش آن از پنل استفاده کنید.").setPositiveButton("حذف",(d,w)->{try(Store db=new Store(this)){db.getWritableDatabase().delete("banks","_id=?",new String[]{Long.toString(id)});}banks();}).setNegativeButton("انصراف",null).show());
        button("بازگشت",this::banks);
    }
    private void bank(long id) {
        if(DirectRelay.mode(this)){directBank(id);return;}
        String name="", card="", sender="", keywords="واریز,بستانکار"; int selected=-1;
        if (id>=0) try (Store db=new Store(this); Cursor c=db.getReadableDatabase().rawQuery("SELECT name,card,sender,keywords,sub FROM banks WHERE _id=?",new String[]{Long.toString(id)})) {
            if(c.moveToFirst()){name=c.getString(0);card=c.getString(1);sender=c.getString(2);keywords=c.getString(3);selected=c.getInt(4);}
        }
        screen(id<0?"افزودن بانک":"ویرایش بانک");
        label("فرستنده دقیق پیامک هر بانک را وارد کنید (برای نمونه POSTBANK). همان فرستنده باید در داشبورد هم ثبت شده باشد. اسم مخاطب در دفترچه تلفن ملاک نیست. اگر انتخاب سیم مشخص مشکل دارد، هر دو سیم‌کارت را انتخاب کنید.",14);
        EditText n=field("نام بانک",name), ca=field("شماره کارت یا چهار رقم آخر (اختیاری)",card), se=field("فرستنده دقیق پیامک",sender), kw=field("عبارت‌های واریز، جداشده با ویرگول",keywords);
        label("سیم‌کارت دریافت پیامک",14);
        ArrayList<String> labels=new ArrayList<>(); ArrayList<Integer> ids=new ArrayList<>();
        labels.add("هر دو سیم‌کارت");ids.add(-1);
        if(checkSelfPermission(Manifest.permission.READ_PHONE_STATE)==PackageManager.PERMISSION_GRANTED) {
            List<SubscriptionInfo> sims=getSystemService(SubscriptionManager.class).getActiveSubscriptionInfoList();
            if(sims!=null) for(SubscriptionInfo s:sims){ids.add(s.getSubscriptionId());labels.add("سیم " +(s.getSimSlotIndex()+1)+" — "+s.getDisplayName());}
        } else {
            label("برای انتخاب سیم مشخص، مجوز تلفن را بدهید و دوباره این صفحه را باز کنید.",14);
            button("مجوز انتخاب سیم‌کارت",()->requestPermissions(new String[]{Manifest.permission.READ_PHONE_STATE},11));
        }
        if(!ids.contains(selected)){ids.add(selected);labels.add("سیم ذخیره‌شده (اکنون در دسترس نیست)");}
        Spinner sim=new Spinner(this);sim.setAdapter(new ArrayAdapter<>(this,android.R.layout.simple_spinner_dropdown_item,labels)); sim.setSelection(ids.indexOf(selected));page.addView(sim);
        button("ذخیره",()->{
            if(n.getText().toString().trim().isEmpty()||se.getText().toString().trim().isEmpty()||kw.getText().toString().trim().isEmpty()){toast("نام بانک، فرستنده و عبارت واریز را کامل کنید.");return;}
            ContentValues v=new ContentValues();v.put("name",n.getText().toString().trim());v.put("card",ca.getText().toString().trim());v.put("sender",DepositFilter.sender(se.getText().toString()));v.put("keywords",kw.getText().toString());v.put("sub",ids.get(sim.getSelectedItemPosition()));
            try(Store db=new Store(this)){if(id<0)db.getWritableDatabase().insertOrThrow("banks",null,v);else db.getWritableDatabase().update("banks",v,"_id=?",new String[]{Long.toString(id)});}
            banks();
        });
        if(id>=0)button("حذف بانک",()->new AlertDialog.Builder(this).setMessage("بانک حذف شود؟ پیام‌های قبلی صف باقی می‌مانند.").setPositiveButton("حذف",(d,w)->{try(Store db=new Store(this)){db.getWritableDatabase().delete("banks","_id=?",new String[]{Long.toString(id)});}banks();}).setNegativeButton("انصراف",null).show());
        button("بازگشت",this::banks);
    }
    private void diagnose(){
        screen(DirectRelay.mode(this)?"عیب‌یابی دریافت و ارسال — Direct":"عیب‌یابی دریافت و ارسال — ۰٫۴");
        button("بازگشت",this::home);
        label("صندوق و فیلترها بدون وارد کردن پیام به صف بررسی می‌شوند. وضعیت اتصال در گزارش بررسی می‌شود؛ پیام ارسال نمی‌شود. گزارش شامل متن پیامک، شماره کارت یا توکن نیست.",14);
        TextView result=new TextView(this);result.setTextSize(15);result.setTextIsSelectable(true);
        Button run=new Button(this);run.setText("شروع عیب‌یابی");page.addView(run);
        Button copy=new Button(this);copy.setText("کپی گزارش عیب‌یابی");copy.setEnabled(false);page.addView(copy);page.addView(result);
        copy.setOnClickListener(v->{((android.content.ClipboardManager)getSystemService(CLIPBOARD_SERVICE)).setPrimaryClip(ClipData.newPlainText("BankRelay Diagnose",result.getText()));toast("گزارش کپی شد");});
        run.setOnClickListener(v->{run.setEnabled(false);copy.setEnabled(false);result.setText("در حال بررسی صندوق، فیلترها، صف و بله؛ ارتباط ممکن است تا حدود ۴۰ ثانیه طول بکشد…");
            new Thread(()->{
                String report;
                try{report=RelayDiagnostics.run(getApplicationContext());}catch(Exception e){report="عیب‌یابی کامل نشد: "+e.getClass().getSimpleName();}
                final String text=report;
                runOnUiThread(()->{if(!isFinishing()&&!isDestroyed()){result.setText(text);run.setEnabled(true);copy.setEnabled(true);}});
            },"relay-diagnose").start();
        });
    }
    private void diagnostics(){
        screen("گزارش دریافت پیامک — ۰٫۴");button("بازگشت",this::home);button("تازه‌سازی",this::diagnostics);
        label("مجوز دریافت: "+(checkSelfPermission(Manifest.permission.RECEIVE_SMS)==PackageManager.PERMISSION_GRANTED?"دارد":"ندارد")+
          "\nمجوز خواندن صندوق: "+(checkSelfPermission(Manifest.permission.READ_SMS)==PackageManager.PERMISSION_GRANTED?"دارد":"ندارد")+
          "\nدریافت: "+(prefs.getBoolean("enabled",false)?"روشن":"خاموش")+
          " | ارسال خودکار: "+((DirectRelay.mode(this)?DirectRelay.ready(this):prefs.getBoolean("auto",false))?"روشن":"خاموش"),16);
        button("عیب‌یابی کامل (Diagnose)",this::diagnose);
        label("آخرین بررسی صندوق: "+prefs.getString("last_recovery_result","هنوز نتیجه‌ای ذخیره نشده")+"\nمبدأ بازیابی: "+android.text.format.DateFormat.format("yyyy/MM/dd HH:mm:ss",prefs.getLong("recovery_since",System.currentTimeMillis())),14);
        button("دادن مجوز پیامک",()->requestPermissions(new String[]{Manifest.permission.RECEIVE_SMS,Manifest.permission.READ_SMS},12));
        button("تنظیمات برنامه و باتری",()->{try{startActivity(new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,android.net.Uri.parse("package:"+getPackageName())));}catch(Exception e){toast("تنظیمات برنامه را از تنظیمات گوشی باز کنید");}});
        label("در تنظیمات Poco، شروع خودکار پس‌زمینه را روشن و محدودیت باتری این برنامه را بردارید. اگر برنامه را توقف اجباری کنید، دوباره بازش کنید.",14);
        Switch recovery=new Switch(this);recovery.setText("بازیابی پیامک‌های جدید از صندوق");recovery.setChecked(prefs.getBoolean("recovery",false));page.addView(recovery);
        label("بازیابی فقط از زمان روشن کردن این گزینه، حداکثر ۲۴ ساعت اخیر است. پیام‌های قدیمی‌تر ارسال نمی‌شوند. فقط پیامک بانک مطابق فیلتر وارد صف می‌شود. بررسی دوره‌ای تابع محدودیت‌های اندروید است.",14);
        recovery.setOnCheckedChangeListener((v,on)->{
            if(on&&checkSelfPermission(Manifest.permission.READ_SMS)!=PackageManager.PERMISSION_GRANTED){recovery.setChecked(false);requestPermissions(new String[]{Manifest.permission.READ_SMS},12);toast("پس از دادن مجوز، بازیابی را روشن کنید");return;}
            prefs.edit().putBoolean("recovery",on).putLong("recovery_since",System.currentTimeMillis()).commit();if(on)SendJob.schedule(this);
        });
        button("بررسی صندوق از زمان فعال‌سازی",()->{new Thread(()->{String result=InboxRecovery.scan(this);SendJob.schedule(this);runOnUiThread(()->{if(!isDestroyed()){toast(result);diagnostics();}});},"sms-recovery").start();});
        label("گزارش فقط فرستنده، سیم و علت پذیرش یا رد را نگه می‌دارد؛ متن پیامک ردشده ذخیره نمی‌شود.",14);
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT at,sender,detail FROM diagnostics ORDER BY _id DESC LIMIT 100",null)){
            if(c.getCount()==0)label("هنوز رویدادی ثبت نشده؛ بعد از نصب یک پیامک جدید دریافت کنید.",16);
            while(c.moveToNext())label(android.text.format.DateFormat.format("MM/dd HH:mm:ss",c.getLong(0))+" • "+c.getString(1)+"\n"+c.getString(2),14);
        }
    }
    private String transaction="";
    private boolean busy=false;
    interface Task { String run() throws Exception; }
    private void network(Task task,Runnable success) {
        if(busy){toast("در حال ارتباط…");return;}busy=true;
        new Thread(()->{String result;boolean ok;
            try{result=task.run();ok=true;}catch(Exception e){result=DirectRelay.mode(this)?DirectRelay.failure(e):e instanceof BaleApi.RpcError?e.getMessage():"ارتباط یا پاسخ بله تأیید نشد. اینترنت و وضعیت حساب را بررسی کنید.";ok=false;}
            final String message=result;final boolean done=ok;
            runOnUiThread(()->{busy=false;if(isFinishing()||isDestroyed())return;new AlertDialog.Builder(this).setMessage(message).setPositiveButton("باشه",null).show();if(done)success.run();});
        },"bale-connect").start();
    }
    private void connection() {
        screen("اتصال حساب شخصی بله");
        label("نسخه آزمایشی غیررسمی؛ کد فقط به سرور بله فرستاده می‌شود. ابتدا ربات را در بله خودت شروع کرده باش.",14);
        label(Vault.has(this)?"نشست ورود روی این گوشی ذخیره شده":"وارد نشده‌اید",16);
        if(!Vault.has(this)) {
            EditText phone=field("شماره موبایل بله","");phone.setInputType(android.text.InputType.TYPE_CLASS_PHONE);
            button("دریافت کد ورود",()->network(()->{transaction=new BaleApi(this).start(phone.getText().toString());return "کد درخواست شد؛ پیامک یا پیام ورود در بله را بررسی کن.";},()->{}));
            EditText code=field("کد ورود","");code.setInputType(android.text.InputType.TYPE_CLASS_NUMBER|android.text.InputType.TYPE_NUMBER_VARIATION_PASSWORD);code.setSaveEnabled(false);
            button("تأیید کد",()->{if(transaction.isEmpty()){toast("ابتدا کد را درخواست کنید");return;}String value=DepositFilter.normalize(code.getText().toString().trim());code.setText("");network(()->{new BaleApi(this).verify(transaction,value,false);return "ورود انجام شد. حالا مقصد را بررسی و پیام آزمایشی بفرست.";},this::connection);});
            EditText password=field("رمز دومرحله‌ای (فقط اگر بله درخواست کرد)","");password.setInputType(129);password.setSaveEnabled(false);
            button("تأیید رمز دومرحله‌ای",()->{if(transaction.isEmpty()){toast("ابتدا کد را درخواست کنید");return;}String value=password.getText().toString();password.setText("");network(()->{new BaleApi(this).verify(transaction,value,true);return "ورود انجام شد";},this::connection);});
        }
        EditText target=field("نام کاربری ربات",prefs.getString("target","@Jay24x7Pusbank_bot"));
        button("بررسی و ذخیره مقصد",()->{
            String s=target.getText().toString().trim();if(!s.matches("@[A-Za-z0-9_]{3,64}")){toast("نام کاربری را با @ وارد کنید");return;}
            network(()->{long id=new BaleApi(this).resolve(s);prefs.edit().putString("target",s).putString("verified_target",s).putLong("peer",id).putBoolean("tested",false).putBoolean("auto",false).commit();return "مقصد پیدا شد: "+s+"\nشناسه: "+id;},this::connection);
        });
        button("ارسال پیام آزمایشی به ربات ذخیره‌شده",()->{
            long peer=prefs.getLong("peer",0);if(peer<=0){toast("ابتدا مقصد را بررسی کنید");return;}
            new AlertDialog.Builder(this).setMessage("پیام «آزمایش اتصال پیام‌رسان واریز» به "+prefs.getString("verified_target","")+" فرستاده شود؟").setNegativeButton("انصراف",null).setPositiveButton("ارسال",(d,w)->network(()->{new BaleApi(this).send(peer,new java.security.SecureRandom().nextLong()&Long.MAX_VALUE,"آزمایش اتصال پیام‌رسان واریز");prefs.edit().putBoolean("tested",true).commit();return "بله ارسال پیام آزمایشی را تأیید کرد.";},this::connection)).show();
        });
        Switch auto=new Switch(this);auto.setText("ارسال خودکار واریزهای جدید");auto.setChecked(prefs.getBoolean("auto",false));page.addView(auto);
        auto.setOnCheckedChangeListener((v,on)->{if(on&&(!Vault.has(this)||!prefs.getBoolean("tested",false))){auto.setChecked(false);toast("ابتدا ورود، بررسی مقصد و ارسال آزمایشی را کامل کنید");return;}prefs.edit().putBoolean("auto",on).commit();if(on)SendJob.schedule(this);});
        label("پیام‌های جمع‌آوری‌شده پیش از فعال‌سازی خودکار ارسال نمی‌شوند. با صفحه خاموش، اندروید ممکن است ارسال را به تأخیر بیندازد. نتیجه نامشخص خودکار تکرار نمی‌شود.",14);
        if(Vault.has(this))button("حذف نشست از این گوشی",()->{prefs.edit().putBoolean("auto",false).putBoolean("tested",false).remove("peer").remove("verified_target").commit();Vault.clear(this);try(Store db=new Store(this)){db.getWritableDatabase().execSQL("UPDATE queue SET status='awaiting_connection' WHERE status='pending'");}transaction="";toast("نشست محلی حذف شد؛ برای لغو نشست از تنظیمات دستگاه‌های بله استفاده کنید.");connection();});
        button("بازگشت",this::home);
    }

    private void directConnection(){
        screen("اتصال مستقیم به پنل");
        label("بدون بله • "+DirectRelay.ENDPOINT,14);
        label(DirectRelay.paired(this)?"کلید اتصال روی گوشی ذخیره شده":"کلید اتصال وارد نشده",16);
        label("آخرین ارتباط: "+(prefs.getLong("direct_last_contact",0)>0?android.text.format.DateFormat.format("yyyy/MM/dd HH:mm:ss",prefs.getLong("direct_last_contact",0)):"ثبت نشده"),14);
        String err=prefs.getString("direct_error","");if(!err.isEmpty())label(err,14);
        EditText key=field("کلید ۶۴ کاراکتری از داشبورد","");
        key.setInputType(android.text.InputType.TYPE_CLASS_TEXT|android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD);key.setSaveEnabled(false);
        button("ذخیره کلید و تست اتصال",()->{
            String value=key.getText().toString().trim();key.setText("");
            network(()->{DirectRelay.pair(this,value);DirectRelay.test(this);return "تست موفق: پنل پاسخ ثبت غیرمالی را تأیید کرد. ارسال خودکار را روشن کنید.";},this::directConnection);
        });
        button("تست اتصال بدون پیام مالی",()->network(()->{DirectRelay.test(this);if(prefs.getBoolean("enabled",false))SendJob.schedule(this);return "ارتباط مستقیم با پنل تأیید شد.";},this::directConnection));
        Switch auto=new Switch(this);auto.setText("ارسال خودکار پیامک‌های جدید به پنل");auto.setChecked(prefs.getBoolean("direct_auto",false));page.addView(auto);
        auto.setOnCheckedChangeListener((v,on)->{
            if(on&&(!DirectRelay.paired(this)||!prefs.getBoolean("direct_tested",false))){auto.setChecked(false);toast("ابتدا اتصال را تست کنید");return;}
            SharedPreferences.Editor edit=prefs.edit().putBoolean("direct_auto",on);
            if(on)edit.putLong("direct_since",System.currentTimeMillis());
            edit.commit();
            if(on)SendJob.schedule(this);
        });
        label("پیام‌های قبل از فعال‌سازی ارسال نمی‌شوند. پیام‌های جدید با شناسه ثابت ارسال می‌شوند و فقط پس از پاسخ ثبت سرور، ارسال‌شده محسوب می‌شوند. پردازش خرید و تمدید تابع تنظیمات مالی داشبورد است.",14);
        button("بازگشت",this::home);
    }
    private String relayClock(long ms){
        return ms>0?android.text.format.DateFormat.format("MM/dd HH:mm:ss",ms).toString():"—";
    }
    private void queue() {
        screen("صف پیام‌ها");button("بازگشت",this::home);button("تازه‌سازی",this::queue);
        if(DirectRelay.mode(this))button("بررسی صندوق و راه‌اندازی ارسال",()->{
            if(!prefs.getBoolean("enabled",false)){toast("ابتدا دریافت پیامک را روشن کنید.");return;}
            SendJob.schedule(this);toast("زمان‌بندی ارسال و بازیابی درخواست شد؛ نتیجه در گزارش عیب‌یابی.");
        });
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT bank,body,received,target,status,error,observed,queued,first_try,tries,broadcast,last_failure FROM queue ORDER BY _id DESC LIMIT 100",null)){
            if(c.getCount()==0)label("هنوز پیام واریزی در صف نیست.",16);
            while(c.moveToNext()) {
                label(c.getString(0)+" • "+android.text.format.DateFormat.format("yyyy/MM/dd HH:mm",c.getLong(2)),17);
                String state=c.getString(4);String title=state.equals("sent")?(DirectRelay.mode(this)?"ثبت در صندوق پنل تأیید شد":"ارسال به بله تأیید شد"):state.equals("rejected")?"پیام توسط پنل رد شد":state.equals("pending")?"در صف ارسال":state.equals("sending")?"در حال ارسال":state.equals("uncertain")?"نتیجه نامشخص — بله را بررسی کنید":"ارسال خودکار برای این پیام فعال نبوده";
                label(title+" • "+c.getString(3),14);label(c.getString(1),16);if(!c.getString(5).isEmpty())label(c.getString(5),14);
                if(DirectRelay.mode(this)&&c.getLong(7)>0){
                    String source=c.getInt(10)==1?"رویداد گوشی":"زمان صندوق";
                    label(source+" "+relayClock(c.getLong(6))+" • ورود به صف "+relayClock(c.getLong(7))
                        +"\nاولین تلاش "+relayClock(c.getLong(8))+" • تعداد تلاش "+c.getInt(9),13);
                    if(!c.getString(11).isEmpty())label("آخرین خطای ارسال: "+c.getString(11),13);
                }
            }
        }
        button("حذف همه پیام‌های صف",()->new AlertDialog.Builder(this).setMessage("متن پیام‌های ذخیره‌شده پاک شود؟").setPositiveButton("پاک کردن",(d,w)->{try(Store db=new Store(this)){db.getWritableDatabase().delete("queue",null,null);}queue();}).setNegativeButton("انصراف",null).show());
    }
}
