package ir.jay.bankrelay;

import android.app.Activity;
import android.app.AlertDialog;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import static ir.jay.bankrelay.RelayUi.*;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.*;
import org.json.JSONArray;
import org.json.JSONObject;
import java.text.NumberFormat;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;

/** Private, server-backed conversation. The phone never changes order status. */
public final class DepositConversationActivity extends Activity {
    private JSONObject cached;
    private Button compose;
    private EditText search;
    private boolean composing;
    private final java.util.Set<String> expanded=new java.util.HashSet<>();
    private LinearLayout list,composer;
    private ScrollView scroll;
    private TextView status,pageLabel;
    private Button messages,confirmed,previous,next,send;
    private EditText draft;
    private String view="messages";
    private int page=1;
    private boolean active,busy,more;
    private final Handler timer=new Handler(Looper.getMainLooper());
    private final Runnable tick=new Runnable(){public void run(){if(active){if(page==1&&!busy&&!(composing&&view.equals("messages"))&&search.length()==0)load(false);timer.postDelayed(this,20000);}}};

    private int dp(float x){return Math.round(x*getResources().getDisplayMetrics().density);}
    private GradientDrawable shape(int color){return RelayUi.shape(this,color);}
    private TextView text(String value,int size,int color){
        TextView t=new TextView(this);t.setText(value);t.setTextColor(color);t.setTextSize(size);t.setGravity(Gravity.RIGHT);t.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG);t.setPadding(0,dp(3),0,dp(3));return t;
    }
    private Button button(String value,Runnable run){
        Button b=new Button(this);b.setText(value);style(b,PANEL);b.setTextSize(13);b.setOnClickListener(v->run.run());return b;
    }
    private LinearLayout column(){LinearLayout l=new LinearLayout(this);l.setOrientation(LinearLayout.VERTICAL);return l;}
    private void weight(LinearLayout row,View v){LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(0,-2,1);p.setMargins(dp(3),dp(3),dp(3),dp(3));row.addView(v,p);}
    private LinearLayout row(){LinearLayout r=new LinearLayout(this);r.setOrientation(LinearLayout.HORIZONTAL);return r;}
    @Override public void onCreate(Bundle b){
        setTheme(android.R.style.Theme_Material_NoActionBar);super.onCreate(b);
        if(!DirectRelay.mode(this)){finish();return;}
        if(getIntent().getBooleanExtra("confirmed",false))view="confirmed";
        LinearLayout root=column();
        root.setPadding(dp(12),dp(6),dp(12),dp(4));
        mount(this,root,FEED,tab->{
            if(tab==FEED)return;
            setResult(RESULT_OK,new android.content.Intent().putExtra("tab",tab));
            finish();
        });
        LinearLayout header=row();
        TextView title=text("واریزها",22,INK);title.setTypeface(null,Typeface.BOLD);
        header.addView(title,new LinearLayout.LayoutParams(0,-2,1));
        header.addView(button("تازه‌سازی",()->load(true)));
        compose=button("＋ ارسال دستی",()->{composing=!composing;updateTabs();if(composing){draft.requestFocus();scroll.post(()->scroll.scrollTo(0,0));}});
        header.addView(compose);root.addView(header);
        status=text("در حال اتصال به پنل…",13,MUTED);root.addView(status);
        LinearLayout tabs=row();messages=button("واریزها",()->select("messages"));confirmed=button("تأییدهای پنل",()->select("confirmed"));weight(tabs,messages);weight(tabs,confirmed);root.addView(tabs);
        search=new EditText(this);
        search.setHint("جستجو در این صفحه");search.setHintTextColor(MUTED);search.setTextColor(INK);
        search.setSingleLine(true);search.setTextSize(14);search.setSaveEnabled(false);
        search.addTextChangedListener(new android.text.TextWatcher(){
            public void beforeTextChanged(CharSequence s,int start,int count,int after){}
            public void onTextChanged(CharSequence s,int start,int before,int count){}
            public void afterTextChanged(android.text.Editable e){if(cached!=null)render(cached,true);}
        });
        root.addView(search);
        scroll=new ScrollView(this);scroll.setFillViewport(false);list=column();list.setPadding(0,dp(6),0,dp(6));scroll.addView(list);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        LinearLayout navigation=row();previous=button("قبلی",()->{if(page>1&&!busy){expanded.clear();page--;load(true);}});next=button("بعدی",()->{if(more&&!busy){expanded.clear();page++;load(true);}});pageLabel=text("صفحه ۱",12,MUTED);pageLabel.setGravity(Gravity.CENTER);weight(navigation,previous);weight(navigation,pageLabel);weight(navigation,next);root.addView(navigation);

        composer=column();TextView note=text("ارسال دستی متن واریز • پس از بررسی واریز واقعی در حساب بانکی",12,MUTED);composer.addView(note);
        draft=new EditText(this);draft.setHint("متن پیامک واریز را اینجا جای‌گذاری کنید");draft.setHintTextColor(MUTED);draft.setTextColor(INK);draft.setTextSize(15);draft.setMinLines(2);draft.setMaxLines(5);draft.setGravity(Gravity.TOP|Gravity.RIGHT);draft.setInputType(InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_FLAG_MULTI_LINE);draft.setBackground(shape(PANEL));draft.setPadding(dp(12),dp(8),dp(12),dp(8));draft.setSaveEnabled(false);composer.addView(draft);
        send=button("ارسال به پنل",this::askSend);send.setBackground(shape(BLUE));composer.addView(send);list.addView(composer);
        updateTabs();
    }
    @Override public void onStart(){super.onStart();if(list==null)return;active=true;load(true);timer.removeCallbacks(tick);timer.postDelayed(tick,20000);}
    @Override public void onStop(){active=false;timer.removeCallbacks(tick);super.onStop();}
    private void select(String v){if(busy||view.equals(v))return;view=v;page=1;more=false;cached=null;expanded.clear();search.setText("");list.removeAllViews();list.addView(composer);updateTabs();load(true);}
    private void updateTabs(){
        messages.setBackground(shape(view.equals("messages")?BLUE:PANEL));confirmed.setBackground(shape(view.equals("confirmed")?BLUE:PANEL));
        boolean open=composing&&view.equals("messages");
        compose.setVisibility(view.equals("messages")?View.VISIBLE:View.GONE);
        compose.setText(open?"بستن فرم":"＋ ارسال دستی");
        composer.setVisibility(open?View.VISIBLE:View.GONE);
        search.setVisibility(open?View.GONE:View.VISIBLE);
        if(open&&composer.getParent()==list&&draft.hasFocus())scroll.post(()->scroll.scrollTo(0,0));
        pageLabel.setText("صفحه "+page);previous.setEnabled(!busy&&page>1);next.setEnabled(!busy&&more);send.setEnabled(!busy);
        messages.setEnabled(!busy);confirmed.setEnabled(!busy);
    }
    private String time(long seconds){
        if(seconds<=0)return "—";SimpleDateFormat f=new SimpleDateFormat("yyyy/MM/dd HH:mm:ss",Locale.ROOT);f.setTimeZone(TimeZone.getTimeZone("Asia/Tehran"));return f.format(new Date(seconds*1000));
    }
    private String amount(long value){return value<=0?"مبلغ نامشخص":NumberFormat.getIntegerInstance(Locale.US).format(value)+" ریال";}
    private LinearLayout bubble(int color,boolean reply){
        LinearLayout b=column();b.setBackground(shape(color));b.setPadding(dp(13),dp(10),dp(13),dp(10));LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(-1,-2);p.setMargins(0,dp(4),0,dp(4));list.addView(b,p);return b;
    }
    private void orderCard(LinearLayout b,JSONObject o){
        if(o==null)return;
        b.addView(text(o.optString("type")+" | "+o.optString("user"),16,INK));
        b.addView(text("پلن: "+o.optString("plan")+"\nمبلغ: "+amount(o.optLong("amount"))+"\nپیگیری: "+o.optString("tracking")+" | "+o.optString("id"),13,INK));
        if(o.optLong("paid_at")>0)b.addView(text("زمان تأیید: "+time(o.optLong("paid_at")),12,MUTED));
        if("reserved".equals(o.optString("renew_outcome")))b.addView(text("نتیجه هنگام پرداخت • رزرو پلن",12,GREEN));
        if("renewed".equals(o.optString("renew_outcome")))b.addView(text("نتیجه هنگام پرداخت • تمدید اشتراک",12,GREEN));
        if(o.optLong("processing_s",-1)>=0)b.addView(text("مدت پردازش پنل • "+o.optLong("processing_s")+" ثانیه",12,MUTED));
    }
    private void render(JSONObject r,boolean reset){
        cached=r;
        String query=search.getText().toString().trim().toLowerCase(Locale.ROOT);
        int position=scroll.getScrollY();
        while(list.getChildCount()>1)list.removeViewAt(list.getChildCount()-1);
        int found=0;more=r.optBoolean("has_more");
        boolean available=r.optBoolean("orders_available",false);
        if(!available)list.addView(text("فهرست سفارش‌ها در دسترس نیست؛ نتیجه مالی قابل تأیید نیست.",13,WARN));
        if(view.equals("confirmed"))list.addView(text("سفارش‌های واقعاً تأییدشده در پنل از شروع اتصال (حداکثر ۳۰ روز). این فهرست مستقل از منشأ پرداخت است.",13,MUTED));
        JSONArray items=r.optJSONArray("items");
        if(items==null||items.length()==0)list.addView(text("هنوز موردی در این صفحه ثبت نشده است.",15,MUTED));
        if(items!=null)for(int i=0;i<items.length();i++){
            JSONObject m=items.optJSONObject(i);if(m==null)continue;
            JSONObject info=view.equals("confirmed")?m:m.optJSONObject("order");
            String terms=m.optString("sender")+" "+m.optString("amount")+" "+m.optString("body")
                +(info==null?"":" "+info.optString("user")+" "+info.optString("tracking")+" "+info.optString("plan")+" "+info.optString("id"));
            if(!query.isEmpty()&&!DepositFilter.normalize(terms.toLowerCase(Locale.ROOT)).contains(DepositFilter.normalize(query)))continue;
            found++;
            if(view.equals("confirmed")){
                LinearLayout b=bubble(PANEL,true);b.addView(text("✓ "+DirectRelay.successTitle(m),14,GREEN));orderCard(b,m);continue;
            }
            LinearLayout b=bubble(PANEL,false);
            b.addView(text(m.optString("source").equals("manual")?"ارسال دستی":"پیامک بانکی • "+m.optString("sender","بانک"),13,INK));
            b.addView(text(amount(m.optLong("amount")),17,INK));
            String key=m.optString("id")+"|"+m.optLong("saved_at")+"|"+m.optLong("amount")+"|"+i;
            LinearLayout details=column();
            TextView body=text(m.optString("body"),14,INK);body.setTextIsSelectable(true);details.addView(body);
            b.addView(text("زمان ثبت: "+time(m.optLong("saved_at")),12,MUTED));
            JSONObject timing=m.optJSONObject("delivery");
            if(timing!=null){
                String via="broadcast".equals(timing.optString("via"))?"دریافت مستقیم":"بازیابی از صندوق";
                details.addView(text(via+" • "+time(timing.optLong("received_ms")/1000)
                    +"\nورود به صف "+time(timing.optLong("queued_ms")/1000)
                    +"\nاولین تلاش "+time(timing.optLong("first_try_ms")/1000)
                    +" • "+timing.optInt("attempts")+" تلاش",12,MUTED));
            }
            if(m.optInt("repeat_count")>0)b.addView(text("دریافت مجدد همین پیام • "+m.optInt("repeat_count")+" بار",12,MUTED));
            LinearLayout reply=b;
            String result=m.optString("result");String title;int color=WARN;
            switch(result){
                case "confirmed":title="✓ "+DirectRelay.successTitle(m.optJSONObject("order"));color=GREEN;break;
                case "already_confirmed":
                    title="✓ پرداخت این سفارش قبلا تایید شده است";
                    color=GREEN;break;
                case "previously_received":title="واریز قبلاً ثبت شده؛ وضعیت اشتراک را بررسی کنید";break;
                case "clock_pending":case "clock_review":case "payment_disabled":case "bank_format_or_account":case "payment_outside_window":case "unmatched_payment":case "ambiguous_payment":case "order_binding_failed":case "previous_attempt":case "payment_ledger_full":title=DirectRelay.paymentMessage(result);break;
                case "processing":title="واریز ثبت شده؛ عملیات اشتراک در حال انجام";break;
                case "provision_failed":title="واریز ثبت شده؛ عملیات اشتراک ناموفق";color=RED;break;
                case "candidate":title="یک سفارش هم‌مبلغ؛ نیازمند تأیید";break;
                case "ambiguous":title="تطبیق مبهم یا پیام مشابه؛ نیازمند بررسی";break;
                case "unmatched":title="سفارش هم‌مبلغ پیدا نشد";break;
                case "orders_unavailable":title="وضعیت سفارش قابل بررسی نیست";break;
                default:title="پیام دریافت شد؛ نیازمند بررسی";
            }
            reply.addView(text(title,14,color));
            JSONObject execution=m.optJSONObject("execution");
            if("already_confirmed".equals(result)&&execution!=null&&("verified_panel_renewal".equals(execution.optString("confirmation_basis"))||"verified_panel_purchase".equals(execution.optString("confirmation_basis"))))reply.addView(text("موفقیت سفارش در پنل احراز شد؛ پیامک به‌عنوان مدرک این پرداخت ثبت نشده است.",12,MUTED));
            JSONObject order=m.optJSONObject("order");
            if(order!=null&&"confirmed".equals(result)&&order.optString("id").equals(m.optString("origin_order","-"))){
                reply.addView(text("manual".equals(m.optString("source"))?"روش ثبت • ارسال دستی پیام":"روش ثبت • پیامک خودکار",12,MUTED));
            }
            orderCard(reply,order);
            details.setVisibility(expanded.contains(key)?View.VISIBLE:View.GONE);
            Button detail=button(expanded.contains(key)?"بستن جزئیات":"متن پیامک و جزئیات",()->{});
            detail.setTextColor(MUTED);
            detail.setOnClickListener(v->{
                boolean open=details.getVisibility()!=View.VISIBLE;
                if(open)expanded.add(key);else expanded.remove(key);
                details.setVisibility(open?View.VISIBLE:View.GONE);
                detail.setText(open?"بستن جزئیات":"متن پیامک و جزئیات");
            });
            b.addView(detail);b.addView(details);
        }
        if(found==0&&!query.isEmpty())list.addView(text("در این صفحه نتیجه‌ای پیدا نشد",14,MUTED));
        status.setText("آخرین دریافت از پنل: "+time(r.optLong("server_time"))+" • "+r.optInt("total")+" مورد");status.setTextColor(available?GREEN:WARN);
        scroll.post(()->scroll.scrollTo(0,reset?0:position));
    }
    private void load(boolean reset){
        if(!active||busy)return;
        busy=true;updateTabs();final String wanted=view;final int current=page;
        new Thread(()->{
            JSONObject r=null;String error="";
            try{r=DirectRelay.feed(getApplicationContext(),wanted,current);}catch(Exception e){error=DirectRelay.failure(e);}
            final JSONObject result=r;final String failure=error;
            runOnUiThread(()->{
                busy=false;if(isFinishing()||isDestroyed())return;updateTabs();
                if(!active)return;
                if(result!=null){
                    if("confirmed".equals(wanted)&&current==1&&result.optBoolean("orders_available")){
                        JSONObject latest=result.optJSONArray("items").optJSONObject(0);
                        getSharedPreferences("settings",0).edit().putLong("ui_paid",latest==null?0:latest.optLong("paid_at")*1000)
                            .putLong("ui_paid_check",System.currentTimeMillis()).apply();
                    }
                    render(result,reset);updateTabs();
                }
                else{if(cached!=null){page=cached.optInt("page",1);updateTabs();}status.setText("ارتباط تأیید نشد: "+failure+"؛ موارد قبلی ممکن است قدیمی باشند");status.setTextColor(WARN);}
            });
        },"direct-conversation-feed").start();
    }
    private void askSend(){
        String body=draft.getText().toString().trim();if(body.isEmpty()){Toast.makeText(this,"متن واریز را وارد کنید",Toast.LENGTH_SHORT).show();return;}
        new AlertDialog.Builder(this).setTitle("ارسال دستی").setMessage("آیا اصل واریز را در حساب بانکی بررسی کرده‌اید؟ در صورت تطبیق یکتای مبلغ، زمان و حساب مقصد، خرید یا تمدید واقعی انجام می‌شود.")
          .setNegativeButton("انصراف",null).setPositiveButton("واریز را بررسی کردم؛ ارسال",(d,w)->sendManual(body)).show();
    }
    private void sendManual(String body){
        if(busy)return;busy=true;updateTabs();
        new Thread(()->{
            String ack=null,error="";try{ack=DirectRelay.manual(getApplicationContext(),body);}catch(Exception e){error=DirectRelay.failure(e);}
            final String result=ack,failure=error;
            runOnUiThread(()->{
                busy=false;if(isFinishing()||isDestroyed())return;updateTabs();
                if(result!=null){if(draft.getText().toString().trim().equals(body)){draft.setText("");composing=false;}page=1;Toast.makeText(this,DirectRelay.paymentMessage(result),Toast.LENGTH_LONG).show();load(true);}
                else{status.setText("ثبت دستی تأیید نشد: "+failure+"؛ متن برای تلاش مجدد حفظ شد");status.setTextColor(WARN);}
            });
        },"direct-conversation-send").start();
    }
}
