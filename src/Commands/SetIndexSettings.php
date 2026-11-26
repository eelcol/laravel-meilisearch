<?php

namespace Eelcol\LaravelMeilisearch\Commands;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Concerns\HasMeilisearchTextFilters;
use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Illuminate\Support\Facades\File;

class SetIndexSettings extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'meilisearch:set-index-settings {--mshost=} {--mskey=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set index settings for Meilisearch';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if ($this->option('mshost') && $this->option('mskey')) {
            $connector = new MeilisearchConnector([
                'host' => $this->option('mshost'),
                'key' => $this->option('mskey')
            ]);
            app()->instance('meilisearch', $connector);
        }

        $files = File::allFiles(base_path('database/meilisearch'));

        foreach ($files as $file) {
            $filename = $file->getFilename();
            $index = str_replace("." . $file->getExtension(), "", $filename);

            // require the file
            $config = File::getRequire($file->getRealPath());

            // first create the index if it does not exist yet
            if (!Meilisearch::indexExists($index)) {
                Meilisearch::createIndex($index, $config['primaryKey'] ?? 'id')->wait();

                $this->info("Index '" . $index . "' created");
            }

            $task = Meilisearch::syncSettings($index, $this->settingsFromConfig($config));

            if (is_null($task)) {
                $this->line("Settings of index '" . $index . "' are up to date");
            } else {
                $this->info("Settings of index '" . $index . "' are being updated (task " . $task->getUid() . ")");
            }
        }

        return 0;
    }

    /**
     * Translate the index config file into Meilisearch settings.
     * Any Meilisearch setting can be given under the 'settings' key.
     */
    protected function settingsFromConfig(array $config): array
    {
        $settings = [
            'filterableAttributes' => $config['filters'] ?? [],
            'searchableAttributes' => $config['search'] ?? [],
            'sortableAttributes' => $config['sortable'] ?? [],
            // Meilisearch defaults to 1.000 hits and 100 facet values, which is often too limiting
            'pagination' => ['maxTotalHits' => $config['max_total_hits'] ?? 10000],
            'faceting' => ['maxValuesPerFacet' => $config['max_values_per_facet'] ?? 1000],
        ];

        if (isset($config['ranking'])) {
            $settings['rankingRules'] = $config['ranking'];
        }

        $textFilters = $this->textFiltersFromConfig($config);
        if (!empty($textFilters)) {
            $settings['filterableAttributes'] = array_merge(
                $settings['filterableAttributes'],
                Meilisearch::getTextFilterFilterableAttributes($textFilters)
            );

            if (empty($settings['searchableAttributes']) || in_array('*', $settings['searchableAttributes'], true)) {
                $this->warn(
                    "Index uses text filters, but 'search' does not list the searchable attributes. "
                    . "The generated *__words and *__contains fields will then also be searched, which affects relevancy."
                );
            }
        }

        foreach ($config['settings'] ?? [] as $setting => $value) {
            if (in_array($setting, ['pagination', 'faceting']) && is_array($value)) {
                $value = $value + $settings[$setting];
            }

            $settings[$setting] = $value;
        }

        return $settings;
    }

    /**
     * Text filters from the Eloquent model in 'model' and/or the 'text_filters' key.
     */
    protected function textFiltersFromConfig(array $config): array
    {
        $textFilters = $config['text_filters'] ?? [];

        if (isset($config['model'])) {
            $model = $config['model'];

            if (!class_exists($model) || !method_exists($model, 'getMeilisearchTextFilters')) {
                throw new InvalidArgumentException(
                    "'model' must be the Eloquent model that is sent to Meilisearch and uses the "
                    . HasMeilisearchTextFilters::class . " trait, '{$model}' does not. "
                    . "Note: this is not a class used with castAs() for search results."
                );
            }

            $textFilters = array_merge(
                TextFilters::normalizeDeclaration((new $model())->getMeilisearchTextFilters()),
                TextFilters::normalizeDeclaration($textFilters)
            );
        }

        return $textFilters;
    }
}
