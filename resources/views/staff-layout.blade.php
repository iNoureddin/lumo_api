<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>LUMO · @yield('title')</title>
<style>
*{box-sizing:border-box}
:root{--ink:#251e1b;--line:#e7e2dc;--accent:#ff703c;--quiet:#736961}
body{margin:0;font:15px/1.5 "Segoe UI",system-ui,sans-serif;background:#f7f6f3;color:var(--ink)}
a{color:inherit;text-underline-offset:4px}
header,nav,.row,.toolbar,.product,.order,.options{display:flex;align-items:center;gap:16px}
header{background:var(--ink);color:white;padding:18px max(5vw,calc((100vw - 1160px)/2));justify-content:space-between}
.logo{font-size:24px;font-weight:900;letter-spacing:-1.4px;text-decoration:none}
.logo span{color:var(--accent)}
nav a,nav button{color:#fff;background:transparent;font-size:14px;padding:6px}
main{width:min(90%,1160px);margin:42px auto 100px}
h1,h2,p{margin:0}
h1{font-size:clamp(30px,4vw,44px);line-height:1.16;letter-spacing:-1.8px}
h2{letter-spacing:-.6px;font-size:22px}
small,.muted{color:var(--quiet);font-size:14px}
.toolbar{justify-content:space-between;margin:32px 0 18px;flex-wrap:wrap}
.card{background:white;border:1px solid var(--line);border-radius:18px;overflow:hidden}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,325px),1fr));gap:16px}
.product{padding:14px;text-decoration:none;transition:border-color .2s,transform .2s}
.product:hover{border-color:var(--accent);transform:translateY(-2px)}
.product img,.preview{width:86px;height:104px;border-radius:10px;object-fit:cover;background:#eeeae7}
.product div,.row>label,.order>div,.options label{flex:1;min-width:0;overflow-wrap:anywhere}
.price{font-weight:650;font-variant-numeric:tabular-nums}
.missing{color:#af3c18}
.order{padding:20px;flex-wrap:wrap;border-bottom:1px solid var(--line);gap:24px}
.order:last-child{border:0}
.order>div{min-width:165px}
.order summary{cursor:pointer}
.order address{white-space:pre-line;font-style:normal}
button,.action{background:var(--accent);color:#231812;border:0;border-radius:11px;padding:12px 20px;text-decoration:none;line-height:1.35;font-family:inherit;font-weight:650;font-size:15px;cursor:pointer}
button:hover,.action:hover{filter:brightness(.93)}
nav button{background:transparent;color:white;font-weight:400}
.secondary{background:#f1efec}
input,textarea{width:100%;display:block;border:1px solid #d5cfc9;border-radius:9px;padding:11px 12px;margin-top:6px;background:white;line-height:1.4;font-family:inherit;font-size:16px;color:var(--ink)}
input:focus,textarea:focus{outline:2px solid var(--accent)}
input[readonly]{background:#f8f7f5;color:#625d57}
label{display:block;font-size:14px;font-weight:600}
form.stack{padding:clamp(18px,4vw,36px);display:grid;gap:18px}
.login{max-width:430px;margin:10vh auto}
.editor{max-width:760px;margin:auto}
.notice,.errors{padding:14px 20px;background:#e4efe5;border-radius:10px;margin-bottom:18px}
.errors{background:#ffebe0;color:#8c2715}
.options{gap:10px;margin:12px 0;align-items:flex-end}
.options button{padding:12px}
.options label:last-of-type{max-width:100px}
@media(max-width:560px){nav{gap:4px}header{padding:14px 4%}.row{flex-wrap:wrap}.row>label{flex-basis:125px}.product img{width:70px;height:90px}.options input{padding:9px 6px}.options{gap:6px}}
@yield('styles')
</style>
</head>
<body>
<header>
    <a class="logo" href="{{ route($portal.'.index') }}">LUMO<span>.</span></a>
    @unless ($isLogin)
        <nav>
            @yield('navigation')
            <form method="post" action="{{ route($portal.'.logout') }}">
                @csrf
                <button>Sign out</button>
            </form>
        </nav>
    @endunless
</header>
<main>
    @if (session('notice'))
        <div role="status" class="notice">{{ session('notice') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="errors">
            @foreach ($errors->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif
    @if ($isLogin)
        <form class="login card stack" method="post" action="{{ route($portal.'.authenticate') }}">
            @csrf
            <h1>@yield('loginTitle')</h1>
            <label>Email address<input type="email" name="email" autocomplete="username" value="{{ old('email') }}" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button>Sign in</button>
            @yield('loginHelp')
        </form>
    @else
        @yield('content')
    @endif
</main>
</body>
</html>
