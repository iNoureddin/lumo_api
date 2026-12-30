<!doctype html>
<html lang="en"><body style="margin:0;background:#f6f5f2;color:#241e1a;font:16px/1.55 Arial,sans-serif">
<div style="padding:28px 12px">
<div style="max-width:460px;margin:auto;padding:30px;background:white;border-radius:18px">
<strong style="font-size:24px;letter-spacing:-1px">LUMO<span style="color:#ff6b35">.</span></strong>
<h1 style="font-size:25px;line-height:1.2">{{ $registration ? 'Verify your email' : 'Reset your password' }}</h1>
<p>Enter this code in LUMO to {{ $registration ? 'finish creating your account' : 'choose a new password' }}.</p>
<div style="background:#fff1eb;color:#902e09;padding:18px 8px;text-align:center;font:bold 32px monospace;letter-spacing:6px;border-radius:12px">{{ $code }}</div>
<p>This code expires in 10 minutes. Keep it private.</p>
<p style="color:#625959;font-size:14px">If you didn’t request this code, you can ignore this email.</p>
</div></div></body></html>
