package ir.jay.bankrelay;
public class RefahFilterTest {
    private static void check(boolean yes,String name){if(!yes)throw new AssertionError(name);System.out.println("OK "+name);}
    public static void main(String[] args){
        String body="بانک رفاه\nحساب123456789\nکارت1,498,340+\nمانده238,415,545\n09/26-16:23";
        String pol="بانک رفاه\nحساب123456789\nپل1,498,120+\nمانده1,923,033\n10/05-18:32";
        String words="واریز,بستانکار";
        check(SmsRules.reason("REFAH","REFAH",0,-1,pol,words).isEmpty(),"Refah POL credit");
        check(DepositFilter.isDeposit(pol.replace("پل1,498,120","پل: ۱٬۴۹۸٬۱۲۰"),words),"POL Persian digits");
        check(!DepositFilter.isDeposit(pol.replace("+","-"),words),"POL debit");
        check(!DepositFilter.isDeposit(pol.replace("پل","پلک"),words),"unknown operation");
        check(!DepositFilter.isDeposit(pol+"\nکارت2,000+",words),"POL conflicting amount");
        check(!SmsRules.reason("OTHER","REFAH",0,-1,pol,words).isEmpty(),"POL unregistered sender");
        check(DepositFilter.isDeposit(body,words),"Refah credit without deposit word");
        check(DepositFilter.isDeposit(body.replace("1,498,340","50,000,000"),words),"Refah large credit");
        check(!DepositFilter.isDeposit(body.replace("340+","340-"),words),"Refah debit");
        check(!DepositFilter.isDeposit(body+"\nرمز ورود 1234",words),"Refah OTP");
        check(!DepositFilter.isDeposit(body+"\nکارت2,000+",words),"conflicting amount");
        check(DepositFilter.isDeposit(body.replace("1,498,340","۱٬۴۹۸٬۳۴۰").replace("\n","\r\n"),words),"Persian digits and CRLF");
        check(SmsRules.reason("REFAH","REFAH",0,-1,body,words).isEmpty(),"registered sender");
        check(!SmsRules.reason("OTHER","REFAH",0,-1,body,words).isEmpty(),"unknown sender rejected");
        check(DepositFilter.isDeposit("واریز به حساب: 123456789\n1,498,340+\n1405/09/26\n16:23\nمانده: 238,415,545 ریال",words),"PostBank unchanged");
    }
}
