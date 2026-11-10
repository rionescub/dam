<!DOCTYPE html>
<html>

<head>
    <title>Herzlichen Glückwunsch! Du hast dich erfolgreich für den Wettbewerb „Danube Art Master {{ date('Y') }}“ registriert!</title>
</head>

<body>
<p>Guten Tag, {{ $user->first_name }}!</p>
<p>Herzlichen Glückwunsch! Du hast dich erfolgreich für den Wettbewerb „Danube Art Master {{ date('Y') }}“ registriert!</p>
<p>Um deine E-Mail-Adresse zu bestätigen, folge bitte dem untenstehenden Link:</p>
<p><a href="{{ $verificationUrl }}">E-Mail bestätigen</a></p>
<p>Was kommt als Nächstes?</p>
<ol>
    <li>Sei kreativ – erstelle ein Kunstwerk, eine Fotografie oder ein Video und reiche es ein.</li>
    <li>Alle Details findest du in den Teilnahmebedingungen: <a href="https://danubeartmaster.eu/de/rulebook">https://danubeartmaster.eu/de/rulebook</a></li>
</ol>
<p>Wenn du dich nicht für den Wettbewerb registriert hast, kannst du diese E-Mail ignorieren.</p>

<p>Viel Erfolg!</p>
<p>Mit freundlichen Grüßen,</p>
<p>Das Danube-Art-Master-Team</p>
</body>

</html>
