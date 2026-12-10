{{-- The admin's sign-in: the site's photo and logo, but clearly the organizers' side --}}
<aside class="dam-auth-aside" style="background-image: url('{{ asset('images/admin/danube.jpg') }}')">
    <div class="dam-auth-aside__top">
        <span class="dam-auth-aside__logo"><img src="{{ asset('images/admin/dam-logo.png') }}" alt="Danube Art Master"></span>
    </div>

    <div class="dam-auth-aside__body">
        <p class="dam-auth-aside__eyebrow">Admin · organizers only</p>
        <h2>Where the contest is run</h2>
        <ul>
            <li>Contests, works and judging</li>
            <li>Results and diplomas</li>
            <li>The texts and pictures of the site</li>
        </ul>
    </div>

    <p class="dam-auth-aside__foot">
        Taking part or judging?
        <a href="{{ config('app.frontend_url') }}">Sign in on the site instead &rarr;</a>
    </p>
</aside>
