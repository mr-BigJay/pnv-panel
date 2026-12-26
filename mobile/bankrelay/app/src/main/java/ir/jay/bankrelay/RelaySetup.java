package ir.jay.bankrelay;

/** State of local opt-ins. Never infer network reachability or payment success here. */
enum RelaySetup {
    CONNECT, PERMISSIONS, BANK, ENABLE, READY;
    static RelaySetup state(boolean tested,boolean allowed,boolean banks,boolean receive,
                            boolean recover,boolean auto){
        if(!tested)return CONNECT;
        if(!allowed)return PERMISSIONS;
        if(!banks)return BANK;
        return receive&&recover&&auto?READY:ENABLE;
    }
    static long since(boolean wasEnabled,long previous,long now){
        return wasEnabled && previous>0 ? previous : now;
    }
}
