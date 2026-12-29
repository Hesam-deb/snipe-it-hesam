<?php

namespace App\Console\Commands;

use App\Support\Css\RtlStylesheet;
use Illuminate\Console\Command;

class BuildRtlStylesheets extends Command
{
    public const FILES = [
        '/css/dist/all.css' => '/css/dist/all-rtl.css',
        '/css/dist/bootstrap-table.css' => '/css/dist/bootstrap-table-rtl.css',
    ];

    /**
     * Arrow icons that mean "next" or "back". Chevrons and angle-left are turned where they are used.
     */
    private const ARROWS = '.fa-angle-right::before,.fa-angles-right::before,.fa-arrow-left::before,.fa-arrow-right::before,'
        .'.fa-arrow-circle-right::before,.fa-long-arrow-alt-right::before,.fa-caret-right::before,'
        .'.fa-square-caret-left::before,.fa-square-caret-right::before{display:inline-block;transform:scaleX(-1)}';

    protected $signature = 'snipeit:rtl-css';

    protected $description = 'Rebuild the right-to-left stylesheets. Run it after every "npm run prod".';

    public function handle(): int
    {
        $manifestPath = public_path('mix-manifest.json');
        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

        foreach (self::FILES as $source => $target) {
            $css = self::build($source);
            file_put_contents(public_path($target), $css);
            $manifest[$target] = $target.'?id='.md5($css);
            $this->info('Wrote public'.$target);
        }

        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        return self::SUCCESS;
    }

    public static function build(string $source): string
    {
        $css = RtlStylesheet::mirror(file_get_contents(public_path($source)));

        return $source === '/css/dist/all.css' ? $css.self::ARROWS : $css;
    }
}
