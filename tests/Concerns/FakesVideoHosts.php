<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Http;

/**
 * Video links are checked on the hosts (App\Services\VideoLinks). Tests that
 * submit a YouTube link but aren't about the check get a public 30-second
 * video, and no request leaves the test.
 */
trait FakesVideoHosts
{
    protected function fakePlayableYoutube(int $seconds = 30): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'www.youtube.com/oembed*' => Http::response(['title' => 'Video'], 200),
            'www.youtube.com/watch*' => Http::response('<script>{"lengthSeconds":"'.$seconds.'"}</script>', 200),
        ]);
    }
}
