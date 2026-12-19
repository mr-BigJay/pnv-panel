<div class="payOrbit">
    <svg class="orbitTrack" viewBox="0 0 300 300" aria-hidden="true">
        <defs><linearGradient id="orbitGreen" x1="0" y1="1" x2="1" y2="0">
            <stop stop-color="#a1fbd0"/><stop offset=".52" stop-color="#51e796"/><stop offset="1" stop-color="#23bb6e"/>
        </linearGradient></defs>
        <circle cx="150" cy="150" r="134" stroke="#204b34"/>
        <circle class="orbitArc" cx="150" cy="150" r="134" pathLength="1" transform="rotate(-90 150 150)" stroke="url(#orbitGreen)"/>
        <g class="orbitPointer"><circle cx="150" cy="16" r="12" fill="#89ffc033"/><circle cx="150" cy="16" r="7" fill="#effbf6"/></g>
    </svg>
    <div class="orbitWaiting">
        <span id="instantPayHead" class="orbitHidden">مهلت پرداخت</span>
        <span id="instantTimer" dir="ltr" role="timer" aria-labelledby="instantPayHead">30:00</span>
        <span class="orbitLabel">مبلغ قابل پرداخت</span>
        <b id="instantAmount" dir="ltr">…</b>
        <span class="orbitRial">ریال</span>
        <button id="copyAmountBtn" type="button" disabled>
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
            <span aria-live="polite">کپی مبلغ</span>
        </button>
    </div>
    <div class="orbitBusy" role="status">
        <i aria-hidden="true"></i>
        <strong>مبلغ دریافت شد</strong>
        <span>در حال پردازش درخواست شما</span>
    </div>
</div>
