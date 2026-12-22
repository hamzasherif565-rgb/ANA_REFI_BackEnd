<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ANA Refi email preferences</title>
<body>
<main>
    @if ($done)
        <p>You have unsubscribed from promotional emails. تم إلغاء الاشتراك في رسائل العروض.</p>
    @else
        <p>Confirm unsubscribe from promotional emails. تأكيد إلغاء الاشتراك في رسائل العروض.</p>
        <form method="post" action="{{ request()->fullUrl() }}">
            @csrf
            <button type="submit">Unsubscribe / إلغاء الاشتراك</button>
        </form>
    @endif
</main>
</body>
</html>
