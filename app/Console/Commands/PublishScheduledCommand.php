<?php

namespace App\Console\Commands;

use App\Models\Page;

/** Every 5 minutes: publish Draft website pages whose Go Live At time has come */
class PublishScheduledCommand extends TrackedCommand
{
    protected $signature = 'et:publish-scheduled {--user= : ID of the admin who ran it}';

    protected $description = 'Publish website pages scheduled to go live';

    protected function work(): array
    {
        $pages = Page::where('status', 'Draft')->whereNotNull('publish_at')->where('publish_at', '<=', now())->get();
        foreach ($pages as $p) {
            $p->update(['status' => 'Published', 'publish_at' => null]);
        }

        return ['OK', $pages->count().' '.str('page')->plural($pages->count()).' published.'];
    }
}
