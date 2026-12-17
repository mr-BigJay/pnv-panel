package ir.jay.bankrelay;
public class RelayScheduleRulesTest {
    private static void check(boolean yes,String name){if(!yes)throw new AssertionError(name);System.out.println("OK "+name);}
    public static void main(String[] args){
        check(RelayScheduleRules.missing(false,-1,12),"missing periodic schedule repaired");
        check(!RelayScheduleRules.missing(true,-1,12),"existing periodic schedule preserved");
        check(!RelayScheduleRules.missing(false,12,12),"active periodic schedule not replaced");
        check(RelayScheduleRules.missing(false,11,12),"periodic restored during immediate worker");
        check(RelayScheduleRules.retryOneShot(true,11,11),"pending immediate work retried");
        check(!RelayScheduleRules.retryOneShot(false,11,11),"empty queue completes");
        check(!RelayScheduleRules.retryOneShot(true,12,11),"periodic uses separate immediate scheduling");
    }
}
