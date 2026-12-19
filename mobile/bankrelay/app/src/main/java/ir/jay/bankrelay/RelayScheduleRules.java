package ir.jay.bankrelay;
final class RelayScheduleRules {
    private RelayScheduleRules(){}
    static long retryDelay(int failures){
        return new long[]{15000,30000,60000,180000,300000,900000}[Math.max(0,Math.min(5,failures-1))];
    }
    static long recoveryStart(long enabledSince,long lastSuccess,long now){
        return Math.max(enabledSince,Math.max(now-86400000L,lastSuccess-120000L));
    }
    static boolean missing(boolean pending,int activeId,int wanted){return !pending&&activeId!=wanted;}
    static boolean retryOneShot(boolean queued,int finishedId,int immediateId){return queued&&finishedId==immediateId;}
}
