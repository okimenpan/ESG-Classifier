<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · ESG Classifier</title>
    <style>
        :root { color-scheme: light; --bg:#f6f7f9; --card:#fff; --text:#1f2933; --muted:#6b7280; --line:#e5e7eb; --accent:#0f766e; --err:#dc2626; }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) { color-scheme: dark; --bg:#111214; --card:#1a1a19; --text:#f3f4f6; --muted:#a1a1aa; --line:#2e2e2c; --accent:#2dd4bf; --err:#f87171; }
        }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:grid; place-items:center; padding:24px 16px; font:14px/1.5 system-ui, -apple-system, Segoe UI, sans-serif; background:var(--bg); color:var(--text); }
        .card { width:100%; max-width:380px; background:var(--card); border:1px solid var(--line); border-radius:10px; padding:24px; }
        h1 { font-size:20px; margin:0 0 4px; }
        .muted { color:var(--muted); }
        label { display:flex; flex-direction:column; gap:4px; font-size:13px; margin-top:14px; }
        input[type=text], input[type=password] { font:inherit; padding:8px 10px; border:1px solid var(--line); border-radius:6px; background:var(--card); color:var(--text); }
        .check { flex-direction:row; align-items:center; gap:6px; }
        button { width:100%; margin-top:18px; background:var(--accent); color:#fff; border:0; border-radius:6px; padding:9px 14px; cursor:pointer; font:inherit; }
        .error { color:var(--err); font-size:13px; margin-top:12px; }
    </style>
</head>
<body>
<form class="card" method="post" action="{{ route('login.store') }}">
    @csrf
    <h1>ESG Classifier</h1>
    <div class="muted">Masuk dengan akun LDAP Kementerian PANRB.</div>

    @if ($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif

    <label>Username atau email
        <input type="text" name="username" value="{{ old('username') }}" placeholder="nama.pengguna" autocomplete="username" autocapitalize="none" required autofocus>
    </label>
    <label>Password
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button type="submit">Masuk</button>
</form>
</body>
</html>
