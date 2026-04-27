<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API 文档访问验证</title>
    <style>
        html, body { margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f7fb;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #1f2937;
        }
        .card {
            width: min(420px, calc(100vw - 32px));
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            padding: 24px;
        }
        .title {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 700;
        }
        .desc {
            margin: 0 0 18px;
            font-size: 14px;
            color: #6b7280;
        }
        .label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 600;
        }
        .input {
            width: 100%;
            height: 42px;
            box-sizing: border-box;
            padding: 0 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            outline: none;
            font-size: 14px;
        }
        .input:focus { border-color: #2563eb; }
        .error {
            margin: 10px 0 0;
            color: #dc2626;
            font-size: 13px;
        }
        .actions { margin-top: 16px; }
        .button {
            width: 100%;
            height: 42px;
            border: 0;
            border-radius: 8px;
            background: #2563eb;
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .back {
            margin-top: 10px;
            text-align: center;
            font-size: 13px;
        }
        .back a { color: #2563eb; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <h1 class="title">API 文档访问验证</h1>
        <p class="desc">请输入查看密码后继续访问文档。</p>

        <form method="post" action="{{ route('apidocs.password.unlock') }}">
            @csrf
            <label class="label" for="password">查看密码</label>
            <input id="password" class="input" type="password" name="password" autocomplete="current-password" required>

            @if($error)
                <p class="error">{{ $error }}</p>
            @endif

            <div class="actions">
                <button class="button" type="submit">进入文档</button>
            </div>
        </form>

        <div class="back">
            <a href="{{ $uiUrl }}">返回文档页</a>
        </div>
    </div>
</body>
</html>
