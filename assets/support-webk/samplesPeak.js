// Telegram Web K, GPL-3.0. Original source included in samplesPeak.ts
export default function getSamplesPeak(samples) {
    let peak = 0;
    for(let i = 0; i < samples.length; ++i){
        const v = Math.abs(samples[i]);
        if (v > peak) peak = v;
    }
    return peak;
}
