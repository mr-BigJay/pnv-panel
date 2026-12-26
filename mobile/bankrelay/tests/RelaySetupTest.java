package ir.jay.bankrelay;

public final class RelaySetupTest {
    public static void main(String[] args) {
        for(int mask=0;mask<64;mask++){
            RelaySetup s=RelaySetup.state((mask&1)!=0,(mask&2)!=0,(mask&4)!=0,
                    (mask&8)!=0,(mask&16)!=0,(mask&32)!=0);
            if((s==RelaySetup.READY)!=(mask==63))throw new AssertionError(mask);
        }
        if(RelaySetup.state(true,true,true,true,true,false)!=RelaySetup.ENABLE
            || RelaySetup.state(false,true,true,true,true,true)!=RelaySetup.CONNECT
            || RelaySetup.state(true,false,true,true,true,true)!=RelaySetup.PERMISSIONS
            || RelaySetup.state(true,true,false,true,true,true)!=RelaySetup.BANK)throw new AssertionError();
        if(RelaySetup.since(true,100,200)!=100 || RelaySetup.since(false,100,200)!=200
            || RelaySetup.since(true,0,200)!=200)throw new AssertionError();
    }
}
