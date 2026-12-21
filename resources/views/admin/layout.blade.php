<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Platform Admin') · Kisan Khata</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .platform-shell{min-height:100vh;background:#f5f7fb;color:#182230}
        .platform-header{background:#fff;border-bottom:1px solid #e5e9f0;padding:16px 24px;display:flex;align-items:center;justify-content:space-between;gap:16px}
        .platform-brand{font-size:20px;font-weight:700;color:#206bc4;text-decoration:none}
        .platform-main{max-width:1200px;margin:0 auto;padding:28px 20px}
        .platform-card{background:#fff;border:1px solid #e5e9f0;border-radius:12px;padding:20px}
        .platform-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:20px 0}
        .platform-stat-label{font-size:13px;color:#667085}.platform-stat-value{font-size:28px;font-weight:700;margin-top:5px}
        .platform-toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}
        .platform-toolbar input,.platform-toolbar select{min-height:42px;border:1px solid #d0d5dd;border-radius:8px;padding:8px 12px;background:#fff}
        .platform-toolbar input{flex:1;min-width:220px}
        .platform-table-wrap{overflow-x:auto}.platform-table{width:100%;border-collapse:collapse;min-width:760px}
        .platform-table th,.platform-table td{padding:13px 12px;border-bottom:1px solid #edf0f4;text-align:left;vertical-align:middle}
        .platform-table th{font-size:12px;color:#667085;font-weight:600;background:#fafbfc}
        .platform-muted{color:#667085;font-size:13px}.platform-pill{display:inline-block;border-radius:20px;padding:4px 9px;font-size:12px;font-weight:600;background:#eef2f6;color:#475467}
        .platform-pill.active{background:#e6f7ed;color:#18794e}.platform-pill.suspended{background:#fff3e0;color:#a15c00}.platform-pill.closed{background:#feeceb;color:#b42318}
        .platform-button{border:0;border-radius:8px;background:#206bc4;color:#fff;padding:10px 15px;font-weight:600;cursor:pointer}
        .platform-login{max-width:430px;margin:8vh auto;padding:24px}.platform-field{display:block;width:100%;padding:11px;border:1px solid #d0d5dd;border-radius:8px;margin:7px 0 16px}
        .platform-error{color:#b42318;font-size:13px}.platform-pagination{margin-top:18px}
        @media(max-width:700px){.platform-grid{grid-template-columns:1fr}.platform-header{padding:14px 16px}.platform-main{padding:20px 12px}}
    </style>
</head>
<body class="platform-shell">
    @yield('body')
</body>
</html>
