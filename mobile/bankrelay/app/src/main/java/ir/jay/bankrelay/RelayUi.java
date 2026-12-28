package ir.jay.bankrelay;

import android.app.Activity;
import android.content.Context;
import android.graphics.drawable.GradientDrawable;
import android.graphics.*;
import android.view.*;
import android.widget.*;
import java.util.function.IntConsumer;

final class RelayUi {
    static final int BG=0xff091321, PANEL=0xff152438, INK=0xfff1f6ff, MUTED=0xffacbed5,
        BLUE=0xff12625f, GREEN=0xff61edcc, WARN=0xfffcd34d, RED=0xfffca5a5;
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
    static final class Mark extends android.graphics.drawable.Drawable {
        final Paint pen=new Paint(Paint.ANTI_ALIAS_FLAG);
        final int kind, size;
        Mark(Context c,int k,int color){
            size=dp(c,23);kind=k;pen.setColor(color);pen.setStyle(Paint.Style.STROKE);
            pen.setStrokeWidth(1.6f);pen.setStrokeCap(Paint.Cap.ROUND);pen.setStrokeJoin(Paint.Join.ROUND);
        }
        public int getIntrinsicWidth(){return size;}
        public int getIntrinsicHeight(){return size;}
        public void setAlpha(int a){pen.setAlpha(a);}
        public void setColorFilter(ColorFilter f){pen.setColorFilter(f);}
        public int getOpacity(){return PixelFormat.TRANSLUCENT;}
        void line(Canvas c,float... xy){
            Path p=new Path();p.moveTo(xy[0],xy[1]);
            for(int i=2;i<xy.length;i+=2)p.lineTo(xy[i],xy[i+1]);
            c.drawPath(p,pen);
        }
        public void draw(Canvas c){
            c.save();c.translate(getBounds().left,getBounds().top);c.scale(size/24f,size/24f);
            switch(kind){
                case HOME:line(c,3,10,12,3,21,10,21,21,15,21,15,14,9,14,9,21,3,21,3,10);break;
                case FEED:line(c,3,9,7,5,11,9);line(c,7,5,7,20);line(c,13,16,17,20,21,16);line(c,17,20,17,5);break;
                case BANKS:line(c,2,9,12,3,22,9,2,9);for(int x=5;x<21;x+=7)line(c,x,12,x,17);line(c,3,20,21,20);break;
                case QUEUE:for(int y=6;y<21;y+=6){line(c,3,y,4,y);line(c,8,y,21,y);}break;
                case SETTINGS:for(int y=5;y<=19;y+=7){int x=y==12?16:8;line(c,3,y,x-2,y);c.drawCircle(x,y,2,pen);line(c,x+2,y,21,y);}break;
            }
            c.restore();
        }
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
        dock.setBackgroundColor(PANEL);
        for(int i=0;i<titles.length;i++){
            int tab=i;
            Button b=new Button(a);
            style(b,0);
            b.setSelected(i==selected);
            b.setText(titles[i]);b.setTextSize(12);b.setPadding(0,gap,0,gap);
            b.setTextColor(i==selected?GREEN:MUTED);
            b.setCompoundDrawablesWithIntrinsicBounds(null,new Mark(a,i,i==selected?GREEN:MUTED),null,null);
            b.setCompoundDrawablePadding(gap);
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
