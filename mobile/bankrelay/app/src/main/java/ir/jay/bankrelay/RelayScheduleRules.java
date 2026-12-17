package ir.jay.bankrelay;
final class RelayScheduleRules {
    private RelayScheduleRules(){}
    static boolean missing(boolean pending,int activeId,int wanted){return !pending&&activeId!=wanted;}
    static boolean retryOneShot(boolean queued,int finishedId,int immediateId){return queued&&finishedId==immediateId;}
}
