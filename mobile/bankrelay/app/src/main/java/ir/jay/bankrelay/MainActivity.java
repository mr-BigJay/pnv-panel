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
import static ir.jay.bankrelay.RelayUi.*;

public class MainActivity extends Activity {
    private int tab=HOME;
    private Runnable back;
    private boolean direct;
    private void navigate(int target){
        if(target==FEED){
            startActivityForResult(new Intent(this,DepositConversationActivity.class),71);
            return;
        }
        tab=target;back=null;
        switch(tab){
            case SETTINGS: settingsPage();break;
            case BANKS: banks();break;
            case QUEUE: queue();break;
            default: dashboard();
        }
    }
    @Override public void onBackPressed(){
        if(direct&&back!=null)back.run();
        else if(direct&&tab!=HOME)navigate(HOME);
        else super.onBackPressed();
    }
    @Override protected void onActivityResult(int request,int result,Intent data){
        super.onActivityResult(request,result,data);
        if(request==71&&result==RESULT_OK&&data!=null)navigate(data.getIntExtra("tab",HOME));
    }
    @Override public void onRequestPermissionsResult(int code,String[] permissions,int[] results){
        super.onRequestPermissionsResult(code,permissions,results);
        if(code==83){if(showingSetup)checklist();else if(tab==HOME)dashboard();else settingsPage();return;}
        if(direct&&code==72){
            if(allowed())toast("مجوزها داده شد. برای شروع، فعال‌سازی را بزنید.");
            else appSettings();
            if(tab==HOME)dashboard();
        }
    }
    private boolean allowed(){
        return checkSelfPermission(Manifest.permission.RECEIVE_SMS)==PackageManager.PERMISSION_GRANTED
            && checkSelfPermission(Manifest.permission.READ_SMS)==PackageManager.PERMISSION_GRANTED;
    }
    private void appSettings(){
        try{startActivity(new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,android.net.Uri.parse("package:"+getPackageName())));}
        catch(Exception e){toast("تنظیمات برنامه را از تنظیمات گوشی باز کنید");}
    }
    private boolean flag(String key){return prefs.getBoolean(key,false);}
    private String state(String key){return flag(key)?"روشن":"خاموش";}
    private long stamp(String key){return prefs.getLong(key,0);}
    private RelaySetup setup(){
        boolean banks;
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT 1 FROM banks LIMIT 1",null)){
            banks=c.moveToFirst();
        }
        return RelaySetup.state(DirectRelay.paired(this)&&flag("direct_tested"),allowed(),banks,
            flag("enabled"),flag("recovery"),flag("direct_auto"));
    }
    private void activate(){
        if(busy||setup()!=RelaySetup.ENABLE){dashboard();return;}
        long now=System.currentTimeMillis();
        prefs.edit().putBoolean("enabled",true).putBoolean("recovery",true).putBoolean("direct_auto",true)
            .putLong("recovery_since",RelaySetup.since(flag("enabled")&&flag("recovery"),stamp("recovery_since"),now))
            .putLong("direct_since",RelaySetup.since(flag("direct_auto"),stamp("direct_since"),now)).apply();
        SendJob.schedule(this);dashboard();
    }
    private void master(){
        if(setup()==RelaySetup.READY){
            new AlertDialog.Builder(this).setTitle("توقف دریافت و ارسال؟")
                .setMessage("دریافت، بازیابی و ارسال خودکار خاموش می‌شوند. پیام‌های قبلی در صف می‌مانند و با فعال‌سازی دوباره خودکار ارسال نمی‌شوند.")
                .setNegativeButton("انصراف",null).setPositiveButton("توقف",(d,w)->{
                    prefs.edit().putBoolean("enabled",false).putBoolean("recovery",false).putBoolean("direct_auto",false).apply();
                    dashboard();
                }).show();
        }else new AlertDialog.Builder(this).setTitle("فعال‌سازی پیام‌رسان واریز")
            .setMessage("دریافت و بازیابی پیامک‌های بانکی و ارسال خودکار به پنل روشن شود؟ پیام‌های قبلی در انتظار اتصال ارسال نمی‌شوند.")
            .setNegativeButton("انصراف",null).setPositiveButton("فعال‌سازی",(d,w)->activate()).show();
    }
    private TextView card(String value,int color){
        TextView t=new TextView(this);t.setText(value);t.setTextSize(14);t.setTextColor(color);
        int p=dp(this,12);t.setBackground(shape(this,PANEL));t.setPadding(p,p,p,p);
        t.setLineSpacing(dp(this,3),1f);t.setTextDirection(View.TEXT_DIRECTION_RTL);
        LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.bottomMargin=dp(this,6);
        page.addView(t,lp);return t;
    }
    private boolean showingSetup;
    private static final class Step {
        final String title,hint;
        final boolean done;
        final Runnable open;
        Step(String title,String hint,boolean done,Runnable open){
            this.title=title;this.hint=hint;this.done=done;this.open=open;
        }
    }
    private void notifications(){
        if(android.os.Build.VERSION.SDK_INT>=33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED
            && !flag("asked_notifications")){
            prefs.edit().putBoolean("asked_notifications",true).apply();
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS},83);
            return;
        }
        try{
            NotificationChannel ch=getSystemService(NotificationManager.class).getNotificationChannel(LinkAlerts.CHANNEL);
            boolean blocked=ch!=null && ch.getImportance()==NotificationManager.IMPORTANCE_NONE;
            startActivity(new Intent(blocked?android.provider.Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS:
                android.provider.Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                .putExtra(android.provider.Settings.EXTRA_APP_PACKAGE,getPackageName())
                .putExtra(android.provider.Settings.EXTRA_CHANNEL_ID,LinkAlerts.CHANNEL));
        }catch(Exception e){appSettings();}
    }
    private static final String MI_SECURITY="com.miui.securitycenter";
    private boolean trySettings(Intent intent){
        try{
            startActivity(intent);
            return true;
        }catch(ActivityNotFoundException | SecurityException unavailable){
            return false;
        }
    }
    private void openPhoneSetup(boolean auto){
        if(auto){
            if(trySettings(new Intent().setClassName(MI_SECURITY,
                    "com.miui.permcenter.autostart.AutoStartManagementActivity")))return;
            if(trySettings(new Intent("miui.intent.action.OP_AUTO_START").setPackage(MI_SECURITY)))return;
            if(trySettings(new Intent(android.provider.Settings.ACTION_SETTINGS))){
                toast("در تنظیمات، «شروع خودکار» یا Autostart را جست‌وجو کنید.");
                return;
            }
        }else{
            if(trySettings(new Intent().setClassName(MI_SECURITY,
                    "com.miui.optimizemanage.settings.LockAppManageActivity")))return;
            if(trySettings(new Intent().setClassName(MI_SECURITY,
                    "com.miui.optimizemanage.settings.SettingsActivity"))){
                toast("قفل برنامه‌ها (Lock apps) را انتخاب کنید.");
                return;
            }
            if(trySettings(new Intent().setClassName(MI_SECURITY,
                    "com.miui.securityscan.ui.settings.SettingsActivity"))){
                toast("افزایش سرعت، سپس قفل برنامه‌ها را باز کنید.");
                return;
            }
            if(trySettings(new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER).setPackage(MI_SECURITY))){
                toast("چرخ‌دنده بالای صفحه، سپس افزایش سرعت و قفل برنامه‌ها");
                return;
            }
        }
        toast("میان‌بر روی این گوشی در دسترس نیست. مراحل راهنما را دنبال کنید.");
    }
    private void manual(boolean auto){
        String key=auto?"setup_start":"setup_lock";
        String hint=auto?
            "در فهرست گوشی، کلید BankRelay Direct را روشن کنید.\n\nاگر فهرست باز نشد\n۱. تنظیمات گوشی (Settings)\n۲. برنامه‌ها (Apps)\n۳. مجوزها (Permissions)\n۴. شروع خودکار در پس‌زمینه (Background autostart)":
            "BankRelay Direct را در فهرست قفل روشن کنید تا با پاک‌سازی همه برنامه‌ها بسته نشود.\n\nمسیر در پوکو\n۱. برنامه امنیت (Security)\n۲. چرخ‌دنده بالای صفحه\n۳. افزایش سرعت (Boost speed)\n۴. قفل برنامه‌ها (Lock apps)\n\nراه دیگر، دکمه مربع پایین گوشی را بزنید، کارت BankRelay را نگه دارید و اگر علامت قفل داشت آن را بزنید.";
        new AlertDialog.Builder(this).setTitle(auto?"شروع خودکار":"قفل در برنامه‌های اخیر")
            .setMessage(hint+"\n\nتیک این مورد دستی است. بعد از بررسی، به همین گزینه برگردید.")
            .setPositiveButton("باز کردن",(d,w)->openPhoneSetup(auto))
            .setNeutralButton(flag(key)?"حذف تأیید":"انجام دادم",(d,w)->{
                prefs.edit().putBoolean(key,!flag(key)).apply();checklist();
            }).setNegativeButton("بستن",null).show();
    }
    private Step[] steps(){
        int banks=0;
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT COUNT(*) FROM banks",null)){
            if(c.moveToFirst())banks=c.getInt(0);
        }
        boolean paired=DirectRelay.paired(this);
        boolean exempt=getSystemService(android.os.PowerManager.class).isIgnoringBatteryOptimizations(getPackageName());
        boolean limited=android.os.Build.VERSION.SDK_INT>=28&&getSystemService(ActivityManager.class).isBackgroundRestricted();
        return new Step[]{
            new Step("کلید اتصال به پنل","ذخیره کلید در اتصال مستقیم",paired,this::directConnection),
            new Step("تست اتصال","بررسی ارتباط با پنل",paired&&flag("direct_tested"),this::directConnection),
            new Step("ثبت بانک‌ها",banks+" بانک ثبت شده",banks>0,()->navigate(BANKS)),
            new Step("مجوز دریافت پیامک","دسترسی پیامک در تنظیمات گوشی",checkSelfPermission(Manifest.permission.RECEIVE_SMS)==PackageManager.PERMISSION_GRANTED,this::appSettings),
            new Step("مجوز خواندن صندوق","برای بازیابی پیام‌های جاافتاده",checkSelfPermission(Manifest.permission.READ_SMS)==PackageManager.PERMISSION_GRANTED,this::appSettings),
            new Step("دریافت پیامک","تنظیمات پیامک‌های بانکی",flag("enabled"),this::settingsPage),
            new Step("ارسال خودکار","ارسال پیامک‌های جدید به پنل",flag("direct_auto"),this::settingsPage),
            new Step("بازیابی پیامک‌ها","بررسی دوره‌ای صندوق",flag("recovery"),this::settingsPage),
            new Step("مصرف باتری","باتری برنامه را روی بدون محدودیت بگذارید",exempt,this::appSettings),
            new Step("اجرای پس‌زمینه","محدودیت پس‌زمینه برنامه",!limited,this::appSettings),
            new Step("اعلان قطع ارتباط","مجوز اعلان‌های ارتباط با پنل",LinkAlerts.available(this),this::notifications),
            new Step("شروع خودکار","باز کردن تنظیمات • تأیید دستی",flag("setup_start"),()->manual(true)),
            new Step("قفل در برنامه‌های اخیر","باز کردن امنیت گوشی • تأیید دستی",flag("setup_lock"),()->manual(false))
        };
    }
    private final class Meter extends android.graphics.drawable.Drawable {
        final int value, size=dp(MainActivity.this,56);
        final android.graphics.Paint pen=new android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG);
        Meter(int percent){value=percent;}
        public int getIntrinsicWidth(){return size;}
        public int getIntrinsicHeight(){return size;}
        public void setAlpha(int a){pen.setAlpha(a);}
        public void setColorFilter(android.graphics.ColorFilter f){pen.setColorFilter(f);}
        public int getOpacity(){return android.graphics.PixelFormat.TRANSLUCENT;}
        public void draw(android.graphics.Canvas c){
            c.save();c.translate(getBounds().left,getBounds().top);c.scale(size/56f,size/56f);
            pen.setStyle(android.graphics.Paint.Style.STROKE);pen.setStrokeWidth(5);
            pen.setColor(0xff30485f);c.drawCircle(28,28,24,pen);
            pen.setStrokeCap(android.graphics.Paint.Cap.ROUND);pen.setColor(GREEN);
            c.drawArc(4,4,52,52,-90,value*3.6f,false,pen);
            pen.setStyle(android.graphics.Paint.Style.FILL);pen.setColor(INK);
            pen.setTextAlign(android.graphics.Paint.Align.CENTER);pen.setTextSize(13);
            c.drawText(value+"٪",28,33,pen);c.restore();
        }
    }
    private void progress(boolean full){
        Step[] list=steps();
        int n=0;
        for(Step s:list)if(s.done)n++;
        int percent=Math.round(100f*n/list.length);
        String count=n+" از "+list.length+" مورد انجام شده";
        TextView header=card(full?count+"     "+percent+"٪\n"+(list.length-n)+" مورد باقی مانده":
            "چک‌لیست راه‌اندازی\n"+count,INK);
        header.setTypeface(null,android.graphics.Typeface.BOLD);
        if(!full){
            header.setCompoundDrawablesWithIntrinsicBounds(new Meter(percent),null,null,null);
            header.setCompoundDrawablePadding(dp(this,8));
            header.setContentDescription("چک‌لیست راه‌اندازی، "+count);
            header.setOnClickListener(v->checklist());
            return;
        }
        ProgressBar bar=new ProgressBar(this,null,android.R.attr.progressBarStyleHorizontal);
        bar.setProgressTintList(android.content.res.ColorStateList.valueOf(GREEN));
        bar.setMax(list.length);bar.setProgress(n);
        page.addView(bar,new LinearLayout.LayoutParams(-1,dp(this,10)));
        if(full)for(int i=0;i<list.length;i++){
            if(i==0)label("تنظیمات اصلی",17);
            if(i==8)label("اجرای پس‌زمینه و هشدارها",17);
            Step s=list[i];
            TextView row=card((s.done?"✓   ":i>=11?"؟   ":"!   ")+s.title+"\n"+s.hint+"    ‹",s.done?GREEN:WARN);
            android.text.SpannableString line=new android.text.SpannableString(row.getText());
            int second=line.toString().indexOf('\n')+1;
            line.setSpan(new android.text.style.ForegroundColorSpan(MUTED),second,line.length(),0);
            line.setSpan(new android.text.style.RelativeSizeSpan(.9f),second,line.length(),0);
            line.setSpan(new android.text.style.StyleSpan(android.graphics.Typeface.BOLD),0,second,0);
            row.setText(line);
            row.setContentDescription(s.title+"، "+(s.done?"انجام شده":"نیاز به بررسی")+"، "+s.hint);
            row.setOnClickListener(v->s.open.run());
        }

    }
    private void checklist(){
        tab=SETTINGS;
        back=this::settingsPage;
        screen("چک‌لیست راه‌اندازی");
        showingSetup=true;
        progress(true);
        button("بازگشت به تنظیمات",this::settingsPage);
    }
    private void health(){
        long contact=stamp("direct_last_contact");
        boolean stale=contact<=0||System.currentTimeMillis()-contact>30*60_000L;
        boolean failed=flag("link_failed")||!prefs.getString("direct_error","").isEmpty();
        boolean ok=!failed&&!stale&&DirectRelay.paired(this)&&flag("direct_tested");
        int battery=getSystemService(android.os.BatteryManager.class).getIntProperty(android.os.BatteryManager.BATTERY_PROPERTY_CAPACITY);
        String title=failed?"تماس ناموفق":ok?"ارتباط اخیر موفق":stale?"نیاز به بررسی ارتباط":"تست اتصال لازم است";
        TextView hero=card("●  "+title+"\nآخرین تماس   "+relayClock(contact)+"\nارسال خودکار "+state("direct_auto")+"     •     باتری "+(battery>=0&&battery<=100?battery+"٪":"—"),ok?GREEN:WARN);
        hero.setBackground(shape(this,ok?0xff0d333c:0xff402f20));
        hero.setCompoundDrawablesWithIntrinsicBounds(new Mark(this,FEED,ok?GREEN:WARN),null,null,null);
        hero.setTextSize(16);hero.setLineSpacing(dp(this,6),1f);
        hero.setOnClickListener(v->directConnection());
        progress(false);
        if(!LinkAlerts.available(this)){
            TextView warning=card("هشدار قطع ارتباط    ‹\nمجوز اعلان‌ها را فعال کنید",WARN);
            warning.setBackground(shape(this,0xff402f20));
            warning.setOnClickListener(v->notifications());
        }
    }
    private void dashboard(){
        screen("پیام‌رسان واریز");
        RelaySetup current=setup();
        health();
        switch(current){
            case CONNECT: button("اتصال به پنل و بررسی کلید",this::directConnection);break;
            case PERMISSIONS: button("دادن مجوز دریافت و خواندن پیامک",()->requestPermissions(
                new String[]{Manifest.permission.RECEIVE_SMS,Manifest.permission.READ_SMS},72));break;
            case BANK: button("افزودن یا دریافت بانک از پنل",()->navigate(BANKS));break;
            case ENABLE: button("فعال‌سازی دریافت، بازیابی و ارسال خودکار",this::master);break;
            case READY: break;
        }
        String error=prefs.getString("direct_error","");
        if(!error.isEmpty())card("آخرین خطای ارتباط\n"+error,RED).setOnClickListener(v->directConnection());
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery(
            "SELECT count(*),sum(status='awaiting_connection'),sum(status='rejected') FROM queue WHERE status!='sent'",null)){
            if(c.moveToFirst()&&c.getInt(0)>0){
                card("نیازمند پیگیری  "+c.getInt(0)+"  •  مشاهده صف ارسال\nارسال غیرفعال هنگام دریافت  "+c.getInt(1)+"  •  رد شده  "+c.getInt(2),WARN)
                    .setOnClickListener(v->navigate(QUEUE));
            }
        }
        label("آخرین واریزها در گوشی",17);
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT bank,received,status FROM queue ORDER BY received DESC LIMIT 3",null)){
            if(c.getCount()==0)label("هنوز پیام واریزی ثبت نشده است.",14);
            while(c.moveToNext()){
                int color="sent".equals(c.getString(2))?GREEN:WARN;
                TextView deposit=card(c.getString(0)+"  •  "+relayClock(c.getLong(1))+"\n"+delivery(c.getString(2)),INK);
                deposit.setCompoundDrawablesWithIntrinsicBounds(null,null,new Mark(this,FEED,color),null);
                deposit.setCompoundDrawablePadding(dp(this,10));
                deposit.setOnClickListener(v->navigate(QUEUE));
            }
        }
        button("مشاهده واریزها و تأییدهای پنل",()->navigate(FEED));
        label("وضعیت گوشی",17);
        card("آخرین تماس با پنل   "+relayClock(stamp("direct_last_contact"))
            +"\nآخرین رویداد پیامک   "+relayClock(stamp("last_sms_broadcast"))
            +"\nآخرین ثبت پیام در پنل   "+relayClock(stamp("last_direct_sent"))
            +"\nآخرین بررسی صندوق   "+relayClock(stamp("inbox_success")),INK);
        int battery=getSystemService(android.os.BatteryManager.class).getIntProperty(android.os.BatteryManager.BATTERY_PROPERTY_CAPACITY);
        boolean exempt=getSystemService(android.os.PowerManager.class).isIgnoringBatteryOptimizations(getPackageName());
        boolean limited=android.os.Build.VERSION.SDK_INT>=28&&getSystemService(ActivityManager.class).isBackgroundRestricted();
        card("باتری  "+(battery>=0&&battery<=100?battery+"٪":"—")+"   •   "+(limited?"پس‌زمینه محدود":exempt?"معاف از بهینه‌سازی":"بهینه‌سازی باتری روشن")
            +"\nآخرین پایان کار پس‌زمینه   "+relayClock(stamp("last_job_finish")),limited||!exempt?WARN:MUTED)
            .setOnClickListener(v->appSettings());
        card(stamp("ui_paid_check")==0?"مشاهده آخرین تأیید پنل":
            "آخرین تأیید پنل  "+relayClock(stamp("ui_paid"))+"\nآخرین بررسی  "+relayClock(stamp("ui_paid_check"))+"  •  به‌روزرسانی",MUTED)
            .setOnClickListener(v->startActivityForResult(new Intent(this,DepositConversationActivity.class).putExtra("confirmed",true),71));
        button("تازه‌سازی وضعیت گوشی",this::dashboard);
        if(current==RelaySetup.READY)button("توقف دریافت و ارسال",this::master);
    }
    private String delivery(String s){
        switch(s){
            case "sent":return "در صندوق پنل ثبت شد";
            case "pending":return "در صف ارسال";
            case "sending":return "در حال ارسال";
            case "rejected":return "رد شده توسط پنل";
            case "awaiting_connection":return "هنگام دریافت، ارسال آماده نبود؛ بررسی دستی لازم است";
            default:return "وضعیت نامشخص";
        }
    }
    private void settingsPage(){
        tab=SETTINGS;back=null;
        screen("تنظیمات");
        progress(false);
        button("اعلان‌های ارتباط با پنل",this::notifications);
        label("پیامک‌های بانکی",17);
        toggle("دریافت پیامک","enabled",Manifest.permission.RECEIVE_SMS);
        toggle("بازیابی از صندوق","recovery",Manifest.permission.READ_SMS);
        toggle("ارسال خودکار پیامک‌های جدید","direct_auto",null);
        label("ارسال خودکار فقط پیام‌های جدید را پوشش می‌دهد. موارد قبلی را در صف ارسال بررسی کنید.",14);
        label("پنل و دسترسی‌ها",17);
        button("کلید و تست اتصال به پنل",this::directConnection);
        button("مجوزها و تنظیمات باتری",this::appSettings);
        label("عیب‌یابی",17);
        button("گزارش دریافت و بررسی صندوق",this::diagnostics);
        button("عیب‌یابی کامل و کپی گزارش",this::diagnose);
        label("BankRelay Direct  1.0.5",13);
    }
    private void toggle(String title,String key,String permission){
        Switch sw=new Switch(this);sw.setText(title);sw.setChecked(flag(key));sw.setTextColor(INK);
        sw.setMinHeight(dp(this,54));page.addView(sw);
        sw.setOnCheckedChangeListener((v,on)->{
            if(on&&permission!=null&&checkSelfPermission(permission)!=PackageManager.PERMISSION_GRANTED){
                settingsPage();requestPermissions(new String[]{permission},12);toast("پس از دادن مجوز دوباره گزینه را روشن کنید");return;
            }
            if(on&&key.equals("direct_auto")&&(!DirectRelay.paired(this)||!flag("direct_tested"))){
                settingsPage();toast("ابتدا اتصال به پنل را تست کنید");return;
            }
            SharedPreferences.Editor e=prefs.edit().putBoolean(key,on);
            if(on)e.putLong(key.equals("direct_auto")?"direct_since":"recovery_since",System.currentTimeMillis());
            e.apply();if(on)SendJob.schedule(this);
        });
    }
    private LinearLayout page;
    private SharedPreferences prefs;
    @Override public void onCreate(Bundle b) {
        direct=DirectRelay.mode(this);
        if(direct)setTheme(android.R.style.Theme_Material_NoActionBar);
        super.onCreate(b); prefs = getSharedPreferences("settings", 0); if(!direct)home();
        if(!direct&&prefs.getBoolean("enabled",false))SendJob.schedule(this);
    }
    @Override protected void onResume(){
        super.onResume();
        if(showingSetup)checklist();
        else if(direct&&tab==HOME&&back==null)dashboard();
        else if(direct&&tab==SETTINGS&&back==null)settingsPage();
        if(DirectRelay.mode(this)&&prefs!=null&&prefs.getBoolean("enabled",false))SendJob.schedule(this);
    }
    private void screen(String title) {
        showingSetup=false;
        ScrollView scroll = new ScrollView(this);
        page = new LinearLayout(this); page.setOrientation(LinearLayout.VERTICAL);
        page.setPadding(28, 48, 28, 32); page.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        scroll.addView(page);
        if(direct){
            int pad=dp(this,14);
            page.setPadding(pad,pad,pad,pad);
            mount(this,scroll,tab,this::navigate);
        }else setContentView(scroll);
        label(title, 25);
    }
    private void label(String s, int size) { TextView t = new TextView(this); t.setText(s); t.setTextSize(size); if(direct){
            t.setTextColor(size>=17?INK:MUTED);
            if(size>=17)t.setTypeface(null,android.graphics.Typeface.BOLD);
            t.setPadding(0,dp(this,8),0,dp(this,8));
        }else t.setPadding(0,16,0,16); page.addView(t); }
    private void button(String title, Runnable run) { Button b = new Button(this);
        if(direct){
            style(b,title.startsWith("فعال‌سازی")?BLUE:PANEL);
            LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.bottomMargin=dp(this,7);b.setLayoutParams(lp);
        }
        b.setText(title); b.setOnClickListener(v -> run.run()); page.addView(b); }
    private EditText field(String title, String value) {
        label(title, 14); EditText e = new EditText(this); e.setText(value); e.setSingleLine(true); page.addView(e); return e;
    }
    private void toast(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }
    private void home() {
        if(direct){navigate(HOME);return;}
        screen("پیام‌رسان واریز");
        label("نسخه آزمایشی ۰٫۴ — پیامک به بله\nابتدا ورود و پیام آزمایشی را انجام دهید.", 16);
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
        button("مقصد بله", this::connection);
        button("صف پیام‌ها", this::queue);
        button("عیب‌یابی کامل (Diagnose)", this::diagnose);
        button("گزارش دریافت و تنظیمات پیامک", this::diagnostics);
        label("فقط پیامک‌های جدید با فرستندهٔ مطابق و عبارت واریز وارد صف می‌شوند. رمز ورود و برداشت کنار گذاشته می‌شوند. اطلاعات بانک برای تطبیق مقصد با سفارش‌های پنل استفاده می‌شود.",14);
    }
    private void banks() {
        if(direct){tab=BANKS;back=null;}
        screen("بانک‌های من"); if(!direct)button("بازگشت",this::home);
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
        back=this::banks;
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
        if(direct)back=this::settingsPage;
        screen(DirectRelay.mode(this)?"عیب‌یابی دریافت و ارسال — Direct":"عیب‌یابی دریافت و ارسال — ۰٫۴");
        button("بازگشت",direct?this::settingsPage:this::home);
        label("صندوق و فیلترها بدون وارد کردن پیام به صف بررسی می‌شوند. وضعیت اتصال در گزارش بررسی می‌شود؛ پیام ارسال نمی‌شود. گزارش شامل متن پیامک، شماره کارت یا توکن نیست.",14);
        TextView result=new TextView(this);result.setTextSize(15);result.setTextIsSelectable(true);
        Button run=new Button(this);run.setText("شروع عیب‌یابی");if(direct)style(run,BLUE);page.addView(run);
        Button copy=new Button(this);copy.setText("کپی گزارش عیب‌یابی");copy.setEnabled(false);if(direct)style(copy,PANEL);page.addView(copy);page.addView(result);
        copy.setOnClickListener(v->{((android.content.ClipboardManager)getSystemService(CLIPBOARD_SERVICE)).setPrimaryClip(ClipData.newPlainText("BankRelay Diagnose",result.getText()));toast("گزارش کپی شد");});
        run.setOnClickListener(v->{run.setEnabled(false);copy.setEnabled(false);result.setText("در حال بررسی صندوق، فیلترها و صف؛ ارتباط ممکن است تا حدود ۴۰ ثانیه طول بکشد…");
            new Thread(()->{
                String report;
                try{report=RelayDiagnostics.run(getApplicationContext());}catch(Exception e){report="عیب‌یابی کامل نشد: "+e.getClass().getSimpleName();}
                final String text=report;
                runOnUiThread(()->{if(!isFinishing()&&!isDestroyed()){result.setText(text);run.setEnabled(true);copy.setEnabled(true);}});
            },"relay-diagnose").start();
        });
    }
    private void diagnostics(){
        if(direct)back=this::settingsPage;
        screen("گزارش دریافت پیامک");button("بازگشت",direct?this::settingsPage:this::home);button("تازه‌سازی",this::diagnostics);
        label("مجوز دریافت: "+(checkSelfPermission(Manifest.permission.RECEIVE_SMS)==PackageManager.PERMISSION_GRANTED?"دارد":"ندارد")+
          "\nمجوز خواندن صندوق: "+(checkSelfPermission(Manifest.permission.READ_SMS)==PackageManager.PERMISSION_GRANTED?"دارد":"ندارد")+
          "\nدریافت: "+(prefs.getBoolean("enabled",false)?"روشن":"خاموش")+
          " | ارسال خودکار: "+((DirectRelay.mode(this)?DirectRelay.ready(this):prefs.getBoolean("auto",false))?"روشن":"خاموش"),16);
        button("عیب‌یابی کامل (Diagnose)",this::diagnose);
        label("آخرین بررسی صندوق: "+prefs.getString("last_recovery_result","هنوز نتیجه‌ای ذخیره نشده")+"\nمبدأ بازیابی: "+android.text.format.DateFormat.format("yyyy/MM/dd HH:mm:ss",prefs.getLong("recovery_since",System.currentTimeMillis())),14);
        button("دادن مجوز پیامک",()->requestPermissions(new String[]{Manifest.permission.RECEIVE_SMS,Manifest.permission.READ_SMS},12));
        button("تنظیمات برنامه و باتری",()->{try{startActivity(new Intent(android.provider.Settings.ACTION_APPLICATION_DETAILS_SETTINGS,android.net.Uri.parse("package:"+getPackageName())));}catch(Exception e){toast("تنظیمات برنامه را از تنظیمات گوشی باز کنید");}});
        label("در تنظیمات Poco، شروع خودکار پس‌زمینه را روشن و محدودیت باتری این برنامه را بردارید. اگر برنامه را توقف اجباری کنید، دوباره بازش کنید.",14);
        if(!direct){
        Switch recovery=new Switch(this);recovery.setText("بازیابی پیامک‌های جدید از صندوق");recovery.setChecked(prefs.getBoolean("recovery",false));page.addView(recovery);
        label("بازیابی فقط از زمان روشن کردن این گزینه، حداکثر ۲۴ ساعت اخیر است. پیام‌های قدیمی‌تر ارسال نمی‌شوند. فقط پیامک بانک مطابق فیلتر وارد صف می‌شود. بررسی دوره‌ای تابع محدودیت‌های اندروید است.",14);
        recovery.setOnCheckedChangeListener((v,on)->{
            if(on&&checkSelfPermission(Manifest.permission.READ_SMS)!=PackageManager.PERMISSION_GRANTED){recovery.setChecked(false);requestPermissions(new String[]{Manifest.permission.READ_SMS},12);toast("پس از دادن مجوز، بازیابی را روشن کنید");return;}
            prefs.edit().putBoolean("recovery",on).putLong("recovery_since",System.currentTimeMillis()).commit();if(on)SendJob.schedule(this);
        });
        }
        button("بررسی صندوق از زمان فعال‌سازی",()->{LinearLayout origin=page;new Thread(()->{String result=InboxRecovery.scan(this);SendJob.schedule(this);runOnUiThread(()->{if(!isDestroyed()&&page==origin){toast(result);diagnostics();}});},"sms-recovery").start();});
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
        if(busy){toast("در حال ارتباط…");return;}busy=true;LinearLayout origin=page;
        new Thread(()->{String result;boolean ok;
            try{result=task.run();ok=true;}catch(Exception e){result=DirectRelay.mode(this)?DirectRelay.failure(e):e instanceof BaleApi.RpcError?e.getMessage():"ارتباط یا پاسخ بله تأیید نشد. اینترنت و وضعیت حساب را بررسی کنید.";ok=false;}
            final String message=result;final boolean done=ok;
            runOnUiThread(()->{busy=false;if(isFinishing()||isDestroyed())return;new AlertDialog.Builder(this).setMessage(message).setPositiveButton("باشه",null).show();if(page==origin&&done)success.run();else if(direct&&tab==HOME&&back==null)dashboard();});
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
        back=tab==HOME?this::home:this::settingsPage;
        screen("اتصال مستقیم به پنل");
        label("بدون بله • "+DirectRelay.ENDPOINT,14);
        label(DirectRelay.paired(this)?"کلید اتصال روی گوشی ذخیره شده":"کلید اتصال وارد نشده",16);
        label("آخرین ارتباط: "+(prefs.getLong("direct_last_contact",0)>0?android.text.format.DateFormat.format("yyyy/MM/dd HH:mm:ss",prefs.getLong("direct_last_contact",0)):"ثبت نشده"),14);
        String err=prefs.getString("direct_error","");if(!err.isEmpty())label(err,14);
        EditText key=field("کلید ۶۴ کاراکتری از داشبورد","");
        key.setInputType(android.text.InputType.TYPE_CLASS_TEXT|android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD);key.setSaveEnabled(false);
        button("ذخیره کلید و تست اتصال",()->{
            String value=key.getText().toString().trim();key.setText("");
            network(()->{DirectRelay.pair(this,value);prefs.edit().remove("ui_paid").remove("ui_paid_check").apply();DirectRelay.test(this);return "تست موفق: پنل پاسخ ثبت غیرمالی را تأیید کرد. ارسال خودکار را روشن کنید.";},this::directConnection);
        });
        button("تست اتصال بدون پیام مالی",()->network(()->{DirectRelay.test(this);if(prefs.getBoolean("enabled",false))SendJob.schedule(this);return "ارتباط مستقیم با پنل تأیید شد.";},this::directConnection));
        button("تنظیمات ارسال خودکار • "+state("direct_auto"),()->navigate(SETTINGS));
        label("پیام‌های قبل از فعال‌سازی ارسال نمی‌شوند. پیام‌های جدید با شناسه ثابت ارسال می‌شوند و فقط پس از پاسخ ثبت سرور، ارسال‌شده محسوب می‌شوند. پردازش خرید و تمدید تابع تنظیمات مالی داشبورد است.",14);
        button("بازگشت",back);
    }
    private String relayClock(long ms){
        return ms>0?android.text.format.DateFormat.format("MM/dd HH:mm:ss",ms).toString():"—";
    }
    private void queue() {
        screen("صف پیام‌ها");if(!direct)button("بازگشت",this::home);button("تازه‌سازی",this::queue);
        if(DirectRelay.mode(this))button("بررسی صندوق و راه‌اندازی ارسال",()->{
            if(!prefs.getBoolean("enabled",false)){toast("ابتدا دریافت پیامک را روشن کنید.");return;}
            SendJob.schedule(this);toast("زمان‌بندی ارسال و بازیابی درخواست شد؛ نتیجه در گزارش عیب‌یابی.");
        });
        try(Store db=new Store(this);Cursor c=db.getReadableDatabase().rawQuery("SELECT bank,body,received,target,status,error,observed,queued,first_try,tries,broadcast,last_failure FROM queue ORDER BY _id DESC LIMIT 100",null)){
            if(c.getCount()==0)label("هنوز پیام واریزی در صف نیست.",16);
            while(c.moveToNext()) {
                if(direct){
                    String detail=c.getString(1)+"\n"+c.getString(5)+" "+c.getString(11)
                        +"\nورود به صف "+relayClock(c.getLong(7))+" • اولین تلاش "+relayClock(c.getLong(8))+" • تعداد تلاش "+c.getInt(9);
                    String status=c.getString(4);
                    card(c.getString(0)+"  •  "+relayClock(c.getLong(2))+"\n"+delivery(status)+"  •  جزئیات","sent".equals(status)?GREEN:WARN)
                        .setOnClickListener(v->new AlertDialog.Builder(this).setTitle("جزئیات پیامک").setMessage(detail).setPositiveButton("بستن",null).show());
                    continue;
                }
                label(c.getString(0)+" • "+android.text.format.DateFormat.format("yyyy/MM/dd HH:mm",c.getLong(2)),17);
                String state=c.getString(4);String title=state.equals("sent")?(DirectRelay.mode(this)?"ثبت در صندوق پنل تأیید شد":"ارسال به بله تأیید شد"):state.equals("rejected")?"پیام توسط پنل رد شد":state.equals("pending")?"در صف ارسال":state.equals("sending")?"در حال ارسال":state.equals("uncertain")?"نتیجه نامشخص — بله را بررسی کنید":"ارسال خودکار برای این پیام فعال نبوده";
                label(title+" • "+c.getString(3),14);label(c.getString(1),16);if(!c.getString(5).isEmpty())label(c.getString(5),14);
            }
        }
        button("حذف همه پیام‌های صف",()->new AlertDialog.Builder(this).setMessage("متن پیام‌های ذخیره‌شده پاک شود؟").setPositiveButton("پاک کردن",(d,w)->{try(Store db=new Store(this)){db.getWritableDatabase().delete("queue",null,null);}queue();}).setNegativeButton("انصراف",null).show());
    }
}
