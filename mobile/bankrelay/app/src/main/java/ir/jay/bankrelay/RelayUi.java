package ir.jay.bankrelay;

import android.app.Activity;
import android.content.Context;
import android.graphics.drawable.GradientDrawable;
import android.view.*;
import android.widget.*;
import java.util.function.IntConsumer;

final class RelayUi {
    static final int BG=0xff0f172a, PANEL=0xff1e293b, INK=0xffe2e8f0, MUTED=0xffacbed5,
        BLUE=0xff2456ac, GREEN=0xff86efac, WARN=0xfffcd34d, RED=0xfffca5a5;
    static final int HOME=0, FEED=1, BANKS=2, QUEUE=3, SETTINGS=4;
    private static final String[] titles={"خانه","واریزها","بانک‌ها","صف ارسال","تنظیمات"};

    static int dp(Context c,float d){return Math.round(c.getResources().getDisplayMetrics().density*d);}
    static GradientDrawable shape(Context c,int color){
        GradientDrawable d=new GradientDrawable();
        d.setCornerRadius(dp(c,13));d.setColor(color);return d;
    }
    static void style(Button b,int color){
        Context c=b.getContext();
        b.setAllCaps(false);b.setTextSize(14);b.setTextColor(INK);
        b.setMinHeight(dp(c,48));b.setMinimumHeight(dp(c,48));b.setMinWidth(0);b.setMinimumWidth(0);
        b.setBackground(shape(c,color));b.setPadding(dp(c,6),dp(c,6),dp(c,6),dp(c,6));
        b.setStateListAnimator(null);
    }
    static void mount(Activity a,View body,int selected,IntConsumer select){
        a.getWindow().setStatusBarColor(BG);
        a.getWindow().setNavigationBarColor(BG);
        a.getWindow().setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_ADJUST_RESIZE);
        LinearLayout shell=new LinearLayout(a);
        shell.setOrientation(LinearLayout.VERTICAL);
        shell.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);
        shell.setBackgroundColor(BG);
        shell.addView(body,new LinearLayout.LayoutParams(-1,0,1));
        LinearLayout dock=new LinearLayout(a);
        int gap=dp(a,4);
        dock.setPadding(gap,gap,gap,gap);
        dock.setBackgroundColor(0xff142038);
        for(int i=0;i<titles.length;i++){
            int tab=i;
            Button b=new Button(a);
            style(b,i==selected?BLUE:0);
            b.setSelected(i==selected);
            b.setText(titles[i]);b.setTextSize(12);b.setPadding(0,gap,0,gap);
            b.setTextColor(i==selected?0xffffffff:MUTED);
            b.setOnClickListener(v->select.accept(tab));
            dock.addView(b,new LinearLayout.LayoutParams(0,-2,1));
        }
        shell.addView(dock);
        if(android.os.Build.VERSION.SDK_INT>=35){
            shell.setOnApplyWindowInsetsListener((v,insets)->{
                android.graphics.Insets s=insets.getInsets(WindowInsets.Type.systemBars()|WindowInsets.Type.ime()|WindowInsets.Type.displayCutout());
                v.setPadding(s.left,s.top,s.right,s.bottom);
                return insets;
            });
        }
        a.setContentView(shell);
    }
}
