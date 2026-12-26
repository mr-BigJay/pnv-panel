package ir.jay.bankrelay;

import java.util.Locale;
import java.util.regex.Pattern;

public final class DepositFilter {
    private DepositFilter() {}
    public static String normalize(String s) {
        StringBuilder b = new StringBuilder();
        for (char c : (s == null ? "" : s).toCharArray()) {
            if (c >= '۰' && c <= '۹') c = (char)('0' + c - '۰');
            if (c >= '٠' && c <= '٩') c = (char)('0' + c - '٠');
            b.append(c == 'ي' ? 'ی' : c == 'ك' ? 'ک' : c);
        }
        return b.toString().toLowerCase(Locale.ROOT).replace('\u200c', ' ');
    }
    public static String sender(String s) {
        s = normalize(s).replaceAll("[\\p{Cf}\\p{Z}]", "").replaceAll("[\\s()\\-]", "");
        if (s.matches("(?:\\+98|0098)9[0-9]{9}")) s = "0" + s.substring(s.length()-10);
        return s;
    }
    private static final String NUM="(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]{1,12})";
    private static final Pattern REFAH_HEADER=Pattern.compile("\\Aبانک[ \\t]+رفاه[ \\t]*(?:\\n|$)");
    private static final Pattern REFAH_CREDIT=Pattern.compile("\\Aبانک[ \\t]+رفاه[ \\t]*\\n[ \\t]*حساب[ \\t]*[:：]?[ \\t]*[0-9]{6,24}[ \\t]*\\n[ \\t]*(?:کارت|پل)[ \\t]*[:：]?[ \\t]*("+NUM+")[ \\t]*\\+[ \\t]*\\n[ \\t]*مانده[ \\t]*[:：]?[ \\t]*("+NUM+")[ \\t]*\\n[ \\t]*([0-9]{1,2})/([0-9]{1,2})[ \\t]*-[ \\t]*([0-9]{1,2}):([0-9]{2})[ \\t]*\\z");
    private static boolean refahCredit(String s){
        java.util.regex.Matcher m=REFAH_CREDIT.matcher(s);
        if(!m.matches())return false;
        try{
            long amount=Long.parseLong(m.group(1).replace(",","")),balance=Long.parseLong(m.group(2).replace(",",""));
            int month=Integer.parseInt(m.group(3)),day=Integer.parseInt(m.group(4)),hour=Integer.parseInt(m.group(5)),minute=Integer.parseInt(m.group(6));
            return amount>=1000&&amount<=999999999999L&&balance<=999999999999L&&month>=1&&month<=12&&day>=1&&day<=(month<=6?31:30)&&hour<=23&&minute<=59;
        }catch(NumberFormatException e){return false;}
    }
    public static boolean isDeposit(String text, String keywords) {
        String s = normalize(text);
        if (Pattern.compile("رمز|کد ورود|کد تایید|کد تأیید|otp|verification|برداشت|خرید از|پرداخت به").matcher(s).find()) return false;
        String normalized=s.replaceAll("\\p{Cf}","").replace('٬',',').replace("\r\n","\n").replace('\r','\n').trim();
        if(REFAH_HEADER.matcher(normalized).find())return refahCredit(normalized);
        for (String k : normalize(keywords).split("[,،\\n]")) {
            if (!k.trim().isEmpty() && s.contains(k.trim())) return true;
        }
        return false;
    }
}
