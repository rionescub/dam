<?php

/*
 * What participants are told when their video link won't play on the site
 * (App\Services\VideoLinks\VideoCheck::message). Keys: "{status}_{host}",
 * falling back to "{status}". Becomes editable per country with the content
 * registry (PLAN-2027.md section 3).
 */
return [
    'unsupported' => 'Paste a link from YouTube, Vimeo, Google Drive or Dropbox. Links from other sites can\'t be played on this site.',

    'folder' => 'This is a link to a folder. Open the video file itself, copy its share link and paste that.',

    'not_video' => 'This link is not a video file. Share the video file itself.',

    'not_found' => 'We couldn\'t find a video at this link. Check that the whole link was copied and that the video hasn\'t been deleted.',

    'private' => 'This video is private, so the judges can\'t watch it. Make it visible to anyone with the link, then paste the link again.',
    'private_youtube' => 'This YouTube video can\'t be played on other sites: it is private, or playing it on other sites is turned off. In YouTube Studio set Visibility to "Public" or "Unlisted" and tick "Allow embedding", then paste the link again.',
    'private_vimeo' => 'This Vimeo video is private. In Vimeo set Privacy to "Public" or "Unlisted", then paste the link again.',
    'private_drive' => 'This Google Drive file is not shared, so the judges can\'t watch it. In Google Drive: Share → General access → "Anyone with the link" → Viewer, then paste the link again.',
    'private_dropbox' => 'This Dropbox link doesn\'t open for other people. In Dropbox: Share → Copy link, with "Anyone with the link can view", then paste the new link.',

    'not_embeddable' => 'This video can\'t be played on other sites. Allow embedding in the video\'s settings, then paste the link again.',
    'not_embeddable_youtube' => 'Playing this YouTube video on other sites is turned off. In YouTube Studio → the video\'s details → Show more → tick "Allow embedding", then paste the link again.',
    'not_embeddable_vimeo' => 'This Vimeo video can\'t be played on other sites. In Vimeo → Privacy → "Where can this be embedded?" → Anywhere, then paste the link again.',

    'too_long' => 'Your video is :duration long. The limit is :limit. Please shorten it and upload it again.',
];
