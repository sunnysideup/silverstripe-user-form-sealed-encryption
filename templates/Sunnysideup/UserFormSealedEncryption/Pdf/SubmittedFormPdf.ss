<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>$Title.XML</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 4px 0; }
        p.meta { color: #666; margin: 0 0 20px 0; }
        dt { font-weight: bold; margin: 0; }
        dd { margin: 4px 0 14px 0; }
    </style>
</head>
<body>
    <h1>$Title.XML</h1>
    <p class="meta">$Date.XML</p>
    <dl>
        <% loop $Fields %>
            <dt><% if $Title %>$Title.XML<% else %>$Name.XML<% end_if %></dt>
            <dd>$FormattedValue</dd>
        <% end_loop %>
    </dl>
</body>
</html>
