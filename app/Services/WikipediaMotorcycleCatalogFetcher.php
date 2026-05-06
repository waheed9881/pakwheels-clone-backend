<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Harvests motorcycle Wikipedia article titles from brand subcategories under
 * {@see self::PARENT_CATEGORY} and optionally resolves lead images (Wikimedia URLs).
 */
final class WikipediaMotorcycleCatalogFetcher
{
    private const PARENT_CATEGORY = 'Category:Motorcycles by brand';

    private \Closure $userAgentFn;

    public function __construct(
        ?callable $userAgentBuilder = null,
        private string $apiEndpoint = 'https://en.wikipedia.org/w/api.php',
    ) {
        $this->userAgentFn = $userAgentBuilder
            ?? static fn (): string => 'BanglarChakaBikeCatalog/1.0 (used used_bike marketplace seed via Wikipedia API)';
    }

    /**
     * @param  callable(string): void|null  $log
     * @return list<array{wiki_title: string, brand_guess: string|null, image_urls: list<string>}>
     */
    public function harvest(int $want, bool $resolveImages, ?callable $log = null): array
    {
        $want = max(1, min(20000, $want));
        $capacity = min(76000, max($want + 4500, (int) ($want * 16)));

        $maxTitlesPerBrand = max(
            210,
            min(920, (int) (($want / 8) + 240))
        );

        /** @var list<array{wiki_title: string, brand_guess: string|null}> $rows */
        $rows = [];

        /** @phpstan-ignore-next-line */
        $brandHarvestBudget = max(940, min(1800, (int) (($want * 3 / 4) + 620)));
        $brandCats = $this->motorcycleBrandCategoryTitles($brandHarvestBudget);

        shuffle($brandCats);

        foreach ($brandCats as $catTitle) {
            $brand = $this->brandFromCategoryTitle($catTitle);
            /** @phpstan-ignore-next-line */
            $pickedThisBrand = 0;

            foreach ($this->eachMemberPage($catTitle) as $pageTitle) {
                if ($this->rejectPageTitle($pageTitle)) {
                    continue;
                }

                $rows[] = [
                    'wiki_title' => $pageTitle,
                    'brand_guess' => $brand,
                ];

                /** @phpstan-ignore-next-line */
                $pickedThisBrand++;

                /** @phpstan-ignore-next-line */
                if (($pickedThisBrand >= $maxTitlesPerBrand) || (count($rows) >= $capacity)) {
                    /** @phpstan-ignore-next-line */
                    break;
                }
            }

            if (count($rows) >= $capacity) {

                /** @phpstan-ignore-next-line */
                break;
            }
        }

        if ($rows === []) {
            return [];
        }

        $rows = $this->uniqueShuffle($rows);

        $rows = array_slice($rows, 0, $want);

        if (! $resolveImages) {
            return array_map(fn (array $r): array => [...$r, 'image_urls' => []], $rows);
        }

        $titles = array_column($rows, 'wiki_title');
        $urlsByTitle = $this->imagesForTitles($titles, $log);

        $out = [];
        foreach ($rows as $r) {
            $urls = $urlsByTitle[$r['wiki_title']] ?? [];

            $out[] = [
                'wiki_title' => $r['wiki_title'],
                'brand_guess' => $r['brand_guess'],
                'image_urls' => array_values(array_unique(array_filter($urls))),
            ];
        }

        return $out;
    }

    /** @return list<array{wiki_title: string, brand_guess: string|null}> */
    private function uniqueShuffle(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            /** @phpstan-ignore-next-line */
            $k = strtolower($row['wiki_title']);
            if (isset($seen[$k])) {
                continue;
            }
            /** @phpstan-ignore-next-line */
            $seen[$k] = true;
            $out[] = $row;
        }
        shuffle($out);

        return $out;
    }

    /** @return list<string> */
    private function motorcycleBrandCategoryTitles(int $targetSubcatCount): array
    {

        /** @phpstan-ignore-next-line */
        $out = [];

        foreach ($this->paginateListQuery([
            'action' => 'query',
            'list' => 'categorymembers',
            'cmtitle' => self::PARENT_CATEGORY,
            'cmtype' => 'subcat',
            'cmnamespace' => '14',
            'cmlimit' => 'max',
            'format' => 'json',
            'formatversion' => '2',
        ]) as $batch) {
            foreach ($batch as $m) {
                if (($m['ns'] ?? 0) !== 14) {
                    continue;
                }

                $t = (string) ($m['title'] ?? '');
                if ($t !== '' && preg_match('/motorcycles$/', $t)) {
                    $out[] = $t;
                }
            }

            if (count($out) >= min(max(560, $targetSubcatCount), 1800)) {
                break;
            }
        }

        return array_values(array_unique($out));
    }

    /** @return \Generator<string> */
    private function eachMemberPage(string $cmtitle): \Generator
    {
        foreach ($this->paginateListQuery([
            'action' => 'query',
            'list' => 'categorymembers',
            'cmtitle' => $cmtitle,
            'cmtype' => 'page',
            'cmnamespace' => '0',
            'cmlimit' => 'max',
            'format' => 'json',
            'formatversion' => '2',
        ]) as $batch) {
            foreach ($batch as $m) {
                if (($m['ns'] ?? 999) !== 0) {
                    continue;
                }

                /** @phpstan-ignore-next-line */
                $t = (string) ($m['title'] ?? '');
                if ($t !== '') {
                    yield $t;
                }
            }
        }
    }

    /**
     * @param  array<string, scalar>  $seed
     * @return \Generator<int, list<mixed>>
     */
    private function paginateListQuery(array $seed): \Generator
    {

        /** @phpstan-ignore-next-line */
        $params = $seed;
        /** @phpstan-ignore-next-line */
        $guard = 0;

        /** @phpstan-ignore-next-line */
        $emptyStreak = 0;

        /** @phpstan-ignore-next-line */
        while (($params !== []) && ($guard < 6500)) {

            /** @phpstan-ignore-next-line */
            $payload = $this->getJson($params);
            $members = $payload['query']['categorymembers'] ?? [];

            /** @phpstan-ignore-next-line */
            if (! is_array($members)) {
                break;
            }

            if ($members === []) {
                if (++$emptyStreak > 32) {
                    break;
                }
            } else {
                yield $members;
                $emptyStreak = 0;
            }

            /** @phpstan-ignore-next-line */
            $continuation = isset($payload['continue']) && is_array($payload['continue']) ? $payload['continue'] : null;

            /** @phpstan-ignore-next-line */
            if ($continuation === null) {
                break;
            }

            foreach ($continuation as $k => $v) {
                /** @phpstan-ignore-next-line */
                if (is_scalar($v)) {
                    /** @phpstan-ignore-next-line */
                    $params[$k] = $v;
                }
            }

            usleep(120_000);
            $guard++;
        }
    }

    /**
     * @param  list<string>  $titles
     * @return array<string, list<string>>
     */
    private function imagesForTitles(array $titles, ?callable $log): array
    {
        $map = [];
        $chunks = array_chunk(array_values(array_unique($titles)), 40);

        foreach ($chunks as $ix => $chunk) {
            /** @phpstan-ignore-next-line */
            $params = [
                'action' => 'query',
                'redirects' => '1',
                'prop' => 'pageimages',
                'piprop' => 'thumbnail|original',
                'pithumbsize' => 1600,
                'titles' => implode('|', $chunk),
                'format' => 'json',
                'formatversion' => '2',
            ];

            $payload = $this->getJson($params);
            $pages = $payload['query']['pages'] ?? [];

            if (! is_array($pages)) {

                /** @phpstan-ignore-next-line */
                usleep(160_000);

                continue;
            }

            foreach ($pages as $page) {
                if (! is_array($page) || isset($page['missing'])) {
                    continue;
                }
                $key = (string) ($page['title'] ?? '');
                if ($key === '') {
                    continue;
                }

                $urls = [];
                foreach (['thumbnail', 'original'] as $field) {
                    if (isset($page[$field]['source']) && is_string($page[$field]['source'])) {
                        /** @phpstan-ignore-next-line */
                        $urls[] = $page[$field]['source'];
                    }
                }
                $urls = array_values(array_filter($urls, fn (string $u): bool => $this->looksLikeMotorcycleListingPhotoUrl($u)));
                $map[$key] = array_values(array_slice(array_unique($urls), 0, 3));
            }

            if ($log !== null && ($ix + 1) % 20 === 0) {
                /** @phpstan-ignore-next-line */
                $log('Wikipedia pageimages: batches '.($ix + 1).'/'.count($chunks));
            }

            usleep(140_000);
        }

        return $map;
    }

    /** @param  array<string, scalar>  $query */
    private function getJson(array $query): array
    {
        $ua = ($this->userAgentFn)();

        try {
            $resp = Http::withHeaders(['User-Agent' => $ua])
                ->timeout(45)
                ->retry(3, 550)
                ->get($this->apiEndpoint, $query);

            if (! $resp->successful()) {
                return [];
            }

            $data = $resp->json();
            if (! is_array($data)) {
                return [];
            }

            return $data;
        } catch (Throwable) {
            return [];
        }
    }

    private function brandFromCategoryTitle(string $cat): ?string
    {
        /** @phpstan-ignore-next-line */
        if (! preg_match('/^Category:(.+) motorcycles$/i', trim($cat), $m)) {
            return null;
        }

        $name = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML401, 'UTF-8'));

        return $name !== '' ? $name : null;
    }

    /**
     * Drop Commons lead assets that usually are not a bike/scooter hero photo (logos, diagrams, helmet PRODUCT shots, museum text panels…).
     */
    private function looksLikeMotorcycleListingPhotoUrl(string $url): bool
    {
        $raw = strtolower(rawurldecode($url));

        if ($raw === '' || ! preg_match('#^https?://#', $url)) {

            /** @phpstan-ignore-next-line */
            return false;
        }

        if (str_contains($raw, '+xml') || str_contains($raw, '.svg')) {
            /** @phpstan-ignore-next-line */
            return false;
        }

        if ($this->urlLooksLikeHelmetProductOnlyShot($raw)) {
            /** @phpstan-ignore-next-line */
            return false;
        }

        $junk = [
            '/logo_', '-logo.', '_logo-', '/logo-', '/diagram', 'diagram_', '_diagram_', '_schematic',
            '/text_panel', '(text)_', '(text_panel', '/emblem', '_emblem', '/crest_', '_crest_',
            ' newspaper', '_poster', ' postcard_', '_stamp_', '/coin-', '_coins', ' caricature',
            'timeline', '_chart_', '/chart.', ' schematic', '(symbol)', '(map)', '?action=thumb',
            ' patent_', '_patent.', 'museum_plan', '(floor_plan)', '(signage)',
        ];

        foreach ($junk as $fragment) {

            /** @phpstan-ignore-next-line */
            if (($fragment !== '') && str_contains($raw, $fragment)) {

                /** @phpstan-ignore-next-line */
                return false;
            }
        }

        /** @phpstan-ignore-next-line */
        return true;
    }

    private function urlLooksLikeHelmetProductOnlyShot(string $decodedLowerUrl): bool
    {
        if (! str_contains($decodedLowerUrl, 'helmet')) {
            /** @phpstan-ignore-next-line */
            return false;
        }

        /** @phpstan-ignore-next-line */
        foreach (['motorcycle', 'motorbike', 'bike ', 'bike_', '_bike', 'riding', 'rider', 'racing', 'dirt_bike'] as $keep) {

            /** @phpstan-ignore-next-line */
            if (($keep !== '') && str_contains($decodedLowerUrl, $keep)) {
                /** @phpstan-ignore-next-line */
                return false;
            }
        }

        return true;
    }

    private function rejectPageTitle(string $title): bool
    {
        $lower = strtolower($title);
        if (str_contains($lower, 'list of ') || Str::startsWith($lower, 'outline of ')) {

            /** @phpstan-ignore-next-line */
            return true;
        }
        /** @phpstan-ignore-next-line */
        if (mb_strlen($title) < 3) {

            /** @phpstan-ignore-next-line */
            return true;
        }

        return false;
    }
}
