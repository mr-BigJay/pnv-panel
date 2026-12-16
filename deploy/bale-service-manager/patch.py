import sys, pathlib, ast, re
mode,src,out=sys.argv[1:]; p=pathlib.Path(src); s=p.read_text()
def replace(old,new):
    global s
    if s.count(old)!=1: raise SystemExit('Unexpected source structure: '+old[:70])
    s=s.replace(old,new,1)
if mode=='listener':
    if 'PNV_BSM_V1' in s: raise SystemExit('Already installed')
    replace('LOG = logging.getLogger("postbank-listener")','''# PNV_BSM_V1
import sys as _bsm_sys
_bsm_sys.path.insert(0, "/opt/pnv-bale-manager")
import health as _bsm
LOG = logging.getLogger("postbank-listener")''')
    replace('async def process_deposit_message(', '@_bsm.busy\nasync def process_deposit_message(')
    replace('        LOG.warning("Skipped old or undated deposit (%s)", source_label)', '        _bsm.update(last_skipped=int(time.time()), skip_reason="old_or_undated")\n        LOG.warning("Skipped old or undated deposit (%s)", source_label)')
    replace('    delivered = False\n    if forward_bot_username:', '    _bsm.update(last_deposit=int(time.time()))\n    delivered = False\n    if forward_bot_username:')
    replace('    ingest_result = {}\n    try:', '    _bsm.update(last_forward_ok=bool(delivered), last_forward_at=int(time.time()))\n    ingest_result = {}\n    try:')
    replace('    if ingest_result.get("ignored"):', '    _bsm.update(last_ingest_at=int(time.time()), last_ingest_http=ingest_result.get("_http"), last_ingest_paid=ingest_result.get("paid") is True)\n    if ingest_result.get("ignored"):')
    replace('    if paid:\n        LOG.info("Payment confirmed via ingest/webhook")','    if paid:\n        _bsm.update(last_payment_confirmed=int(time.time()))\n        LOG.info("Payment confirmed via ingest/webhook")')
    replace('            if not state.poll_initialized:', '''            _sample = next(iter(messages or []), None)
            _bsm.update(last_poll=int(time.time()), poll_error=None, baseline_count=len(messages or []), date_type=type(getattr(_sample,"date",None)).__name__)
            if not state.poll_initialized:''')
    replace('        except Exception as exc:\n            LOG.exception("PostBank poll error: %s", exc)', '''            await _bsm.test(client, bot_cache, forward_bot_username, ingest_url, ingest_secret, resolve_bot_peer, post_ingest)
        except Exception as exc:
            _bsm.update(last_poll_error=int(time.time()), poll_error=type(exc).__name__)
            LOG.exception("PostBank poll error: %s", exc)''')
    replace('    state = ListenerState()\n    bot_cache = BotPeerCache()', '    _bsm.update(started=int(time.time()))\n    state = ListenerState()\n    bot_cache = BotPeerCache()')
    ast.parse(s)
elif mode=='page':
    if 'PNV_BSM_V1' in s: raise SystemExit('Already installed')
    replace("$config = baleLoadConfig();\n$message = '';", "// PNV_BSM_V1\nrequire '/opt/pnv-bale-manager/api.php';\n$config = baleLoadConfig();\n$message = '';")
    replace("    $config = [\n        'enabled'", "    $config = array_merge($config, [\n        'enabled'")
    replace("        'forward_hint' => $config['forward_hint'] ?? ''\n    ];", "        'forward_hint' => $config['forward_hint'] ?? ''\n    ]);")
    replace('<form method="post">', '<form method="post">\n<input type="hidden" name="bsm_csrf" value="<?php echo htmlspecialchars($_SESSION[\'bsm_csrf\'], ENT_QUOTES, \'UTF-8\'); ?>">')
    replace('<div class="steps">', "<?php require '/opt/pnv-bale-manager/widget.php'; ?>\n<div class=\"steps\">")
else: raise SystemExit('invalid mode')
pathlib.Path(out).write_text(s)
