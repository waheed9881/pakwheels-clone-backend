<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;

/**
 * Free “internet pulse” for the homepage new-car strip — Google News RSS (Bangladesh),
 * no API key. Cached at the controller layer.
 *
 * When RSS omits thumbnails, we try Open Graph images from the article URL (parallel, capped),
 * then fall back to curated stock photos matched from brand names in the headline (e.g. Honda).
 */
class BangladeshAutomotiveNewsPulse
{
    /** Max distinct article URLs to scrape for OG images across all feeds (one concurrent pool). */
    private const OG_FETCH_TOTAL_CAP = 12;

    private const OG_HTTP_TIMEOUT_SEC = 7;

    private const OG_CONNECT_TIMEOUT_SEC = 3;

    /**
     * Brand keywords (longest match wins) → automotive stock image (Unsplash, hotlink-friendly sizing).
     *
     * @var array<string, string>
     */
    private const BRAND_STOCK_IMAGES = [
        'mercedes-benz' => 'https://images.unsplash.com/photo-1618843479313-0f57ada92fa8?auto=format&fit=crop&w=1080&q=80',
        'mercedes' => 'https://images.unsplash.com/photo-1618843479313-0f57ada92fa8?auto=format&fit=crop&w=1080&q=80',
        'land rover' => 'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1080&q=80',
        'range rover' => 'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1080&q=80',
        'rolls royce' => 'https://images.unsplash.com/photo-1631295868227-66965fcce0e5?auto=format&fit=crop&w=1080&q=80',
        'aston martin' => 'https://images.unsplash.com/photo-1617814076367-b759c117d7bd?auto=format&fit=crop&w=1080&q=80',
        'alfa romeo' => 'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1080&q=80',
        'general motors' => 'https://images.unsplash.com/photo-1494976388531-d1058494cdd8?auto=format&fit=crop&w=1080&q=80',
        'mitsubishi' => 'https://images.unsplash.com/photo-1583121274602-07169862052b?auto=format&fit=crop&w=1080&q=80',
        'volkswagen' => 'https://images.unsplash.com/photo-1621135802920-ebce4ccb9768?auto=format&fit=crop&w=1080&q=80',
        'chevrolet' => 'https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1080&q=80',
        'renault' => 'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1080&q=80',
        'peugeot' => 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=1080&q=80',
        'porsche' => 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1080&q=80',
        'ferrari' => 'https://images.unsplash.com/photo-1592198084033-aade902d1aae?auto=format&fit=crop&w=1080&q=80',
        'lamborghini' => 'https://images.unsplash.com/photo-1544636331-e26879cd4d9b?auto=format&fit=crop&w=1080&q=80',
        'mclaren' => 'https://images.unsplash.com/photo-1568605117036-5fe5e7bab0b7?auto=format&fit=crop&w=1080&q=80',
        'bugatti' => 'https://images.unsplash.com/photo-1544636331-e26879cd4d9b?auto=format&fit=crop&w=1080&q=80',
        'maserati' => 'https://images.unsplash.com/photo-1617814076367-b759c117d7bd?auto=format&fit=crop&w=1080&q=80',
        'bentley' => 'https://images.unsplash.com/photo-1631295868227-66965fcce0e5?auto=format&fit=crop&w=1080&q=80',
        'hyundai' => 'https://images.unsplash.com/photo-1646735457567-f376173cc496?auto=format&fit=crop&w=1080&q=80',
        'nissan' => 'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1080&q=80',
        'subaru' => 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=1080&q=80',
        'suzuki' => 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?auto=format&fit=crop&w=1080&q=80',
        'toyota' => 'https://images.unsplash.com/photo-1623869675781-80aa31509ffa?auto=format&fit=crop&w=1080&q=80',
        'changan' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'chery' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'haval' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'geely' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'great wall' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'proton' => 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=1080&q=80',
        'isuzu' => 'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1080&q=80',
        'daewoo' => 'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1080&q=80',
        'tesla' => 'https://images.unsplash.com/photo-1560958089-b8f192f758cb?auto=format&fit=crop&w=1080&q=80',
        'mahindra' => 'https://images.unsplash.com/photo-1494976388531-d1058494cdd8?auto=format&fit=crop&w=1080&q=80',
        'tata' => 'https://images.unsplash.com/photo-1494976388531-d1058494cdd8?auto=format&fit=crop&w=1080&q=80',
        'bmw' => 'https://images.unsplash.com/photo-1555215695-3004980ad54e?auto=format&fit=crop&w=1080&q=80',
        'audi' => 'https://images.unsplash.com/photo-1606664515524-ed2f786a0bd6?auto=format&fit=crop&w=1080&q=80',
        'ford' => 'https://images.unsplash.com/photo-1494976388531-d1058494cdd8?auto=format&fit=crop&w=1080&q=80',
        'honda' => 'https://images.unsplash.com/photo-1606611013016-96907817cc19?auto=format&fit=crop&w=1080&q=80',
        'kia' => 'https://images.unsplash.com/photo-1590362893998-a21cdf9de946?auto=format&fit=crop&w=1080&q=80',
        'mazda' => 'https://images.unsplash.com/photo-1617814076367-b759c117d7bd?auto=format&fit=crop&w=1080&q=80',
        'lexus' => 'https://images.unsplash.com/photo-1563720360172-67b8f3dce741?auto=format&fit=crop&w=1080&q=80',
        'jeep' => 'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1080&q=80',
        'mini' => 'https://images.unsplash.com/photo-1555215695-3004980ad54e?auto=format&fit=crop&w=1080&q=80',
        'volvo' => 'https://images.unsplash.com/photo-1621135802920-ebce4ccb9768?auto=format&fit=crop&w=1080&q=80',
        'jaguar' => 'https://images.unsplash.com/photo-1617814076367-b759c117d7bd?auto=format&fit=crop&w=1080&q=80',
        'byd' => 'https://images.unsplash.com/photo-1593941707882-a94bba107316?auto=format&fit=crop&w=1080&q=80',
        'mg' => 'https://images.unsplash.com/photo-1619767886238-09f76bed78fa?auto=format&fit=crop&w=1080&q=80',
    ];

    /** @var list<string>|null */
    private static ?array $brandKeywordsLongestFirst = null;

    /** @return array{latest: array<int, array<string, mixed>>, popular: array<int, array<string, mixed>>, upcoming: array<int, array<string, mixed>>} */
    public function fetchAll(): array
    {
        /** @var array<string, array{query: string, limit: int}> */
        $feeds = [
            'latest' => ['query' => 'new car Bangladesh OR automotive Bangladesh OR car launch Dhaka', 'limit' => 12],
            'popular' => ['query' => 'Toyota Honda Suzuki car Bangladesh sales OR popular car Bangladesh', 'limit' => 12],
            'upcoming' => ['query' => 'upcoming car SUV Bangladesh OR new model car Bangladesh 2026 OR 2027', 'limit' => 12],
        ];

        try {
            $responses = Http::pool(function (Pool $pool) use ($feeds): void {
                foreach ($feeds as $key => $meta) {
                    $pool->as($key)
                        ->timeout(14)
                        ->connectTimeout(5)
                        ->withHeaders([
                            'User-Agent' => 'Mozilla/5.0 (compatible; BanglarChakaEditorial/1.0; +https://banglarchaka.local)',
                            'Accept' => 'application/rss+xml, application/xml, text/xml, */*',
                        ])
                        ->get($this->googleNewsRssUrl($meta['query']));
                }
            });
        } catch (\Throwable $e) {
            Log::warning('BangladeshAutomotiveNewsPulse RSS pool failed', ['message' => $e->getMessage()]);

            return ['latest' => [], 'popular' => [], 'upcoming' => []];
        }

        $out = [];
        foreach ($feeds as $key => $meta) {
            $response = $responses[$key] ?? null;
            if (! $response instanceof Response || ! $response->successful()) {
                $out[$key] = [];

                continue;
            }

            $out[$key] = $this->parseRssBodyIntoItems($response->body(), $meta['limit']);
        }

        return $this->enrichFeedsMissingImages($out);
    }

    private function googleNewsRssUrl(string $query): string
    {
        return 'https://news.google.com/rss/search?q='.rawurlencode($query).'&hl=en-BD&gl=BD&ceid=BD:en';
    }

    /**
     * @return array<int, array{title: string, url: string, image_url: ?string, published_at: ?string, source_name: ?string}>
     */
    private function parseRssBodyIntoItems(string $body, int $limit): array
    {
        $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (! $xml instanceof SimpleXMLElement || ! isset($xml->channel->item)) {
            return [];
        }

        $parsedItems = [];
        foreach ($xml->channel->item as $item) {
            $parsed = $this->parseItem($item);
            if ($parsed !== null) {
                $parsedItems[] = $parsed;
            }
            if (count($parsedItems) >= $limit) {
                break;
            }
        }

        return $parsedItems;
    }

    /**
     * @return array{title: string, url: string, image_url: ?string, published_at: ?string, source_name: ?string}|null
     */
    private function parseItem(SimpleXMLElement $item): ?array
    {
        $title = isset($item->title) ? trim(html_entity_decode((string) $item->title, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        $link = isset($item->link) ? trim((string) $item->link) : '';

        if ($title === '' || $link === '' || ! str_starts_with($link, 'http')) {
            return null;
        }

        $publishedAt = null;
        if (isset($item->pubDate)) {
            $ts = strtotime((string) $item->pubDate);
            $publishedAt = $ts !== false ? gmdate('c', $ts) : null;
        }

        $sourceName = null;
        if (isset($item->source)) {
            $sourceName = trim(html_entity_decode((string) $item->source, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $imageUrl = $this->extractImageUrl($item);

        return [
            'title' => $title,
            'url' => $link,
            'image_url' => $imageUrl,
            'published_at' => $publishedAt,
            'source_name' => $sourceName ?: null,
        ];
    }

    private function extractImageUrl(SimpleXMLElement $item): ?string
    {
        if (isset($item->enclosure['url'])) {
            $u = trim((string) $item->enclosure['url']);
            if (str_starts_with($u, 'http')) {
                return $u;
            }
        }

        $namespaces = $item->getNamespaces(true);
        foreach ($namespaces as $nsUri) {
            $media = $item->children($nsUri);
            if (isset($media->content['url'])) {
                $u = trim((string) $media->content['url']);
                if (str_starts_with($u, 'http')) {
                    return $u;
                }
            }
            if (isset($media->thumbnail['url'])) {
                $u = trim((string) $media->thumbnail['url']);
                if (str_starts_with($u, 'http')) {
                    return $u;
                }
            }
        }

        if (isset($item->description)) {
            $desc = html_entity_decode((string) $item->description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/src=["\'](https?:\/\/[^"\']+)["\']/i', $desc, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * @param  array<string, array<int, array{title: string, url: string, image_url: ?string, published_at: ?string, source_name: ?string}>>  $feeds
     * @return array<string, array<int, array{title: string, url: string, image_url: ?string, published_at: ?string, source_name: ?string}>>
     */
    private function enrichFeedsMissingImages(array $feeds): array
    {
        /** @var array<string, list<int>> */
        $indicesByUrl = [];

        foreach ($feeds as $feedKey => $items) {
            foreach ($items as $idx => $row) {
                $img = $row['image_url'] ?? null;
                if ($img !== null && $img !== '') {
                    continue;
                }
                $url = $row['url'];
                if ($url === '') {
                    continue;
                }
                $indicesByUrl[$url] ??= [];
                $indicesByUrl[$url][] = [$feedKey, $idx];
            }
        }

        $urls = array_slice(array_keys($indicesByUrl), 0, self::OG_FETCH_TOTAL_CAP);

        if ($urls !== []) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($urls): void {
                    foreach (array_values($urls) as $i => $url) {
                        $pool->as((string) $i)
                            ->timeout(self::OG_HTTP_TIMEOUT_SEC)
                            ->connectTimeout(self::OG_CONNECT_TIMEOUT_SEC)
                            ->withHeaders([
                                'User-Agent' => 'Mozilla/5.0 (compatible; BanglarChakaEditorial/1.1; +https://banglarchaka.local)',
                                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                            ])
                            ->get($url);
                    }
                });

                foreach (array_values($urls) as $i => $url) {
                    $response = $responses[(string) $i] ?? null;
                    if (! $response instanceof Response || ! $response->successful()) {
                        continue;
                    }
                    $og = $this->extractOgImageFromHtml($response->body());
                    if ($og === null) {
                        continue;
                    }
                    foreach ($indicesByUrl[$url] ?? [] as $coord) {
                        [$feedKey, $idx] = $coord;
                        $feeds[$feedKey][$idx]['image_url'] = $og;
                    }
                }
            } catch (\Throwable $e) {
                Log::debug('BangladeshAutomotiveNewsPulse OG enrich skipped', ['message' => $e->getMessage()]);
            }
        }

        foreach ($feeds as $feedKey => $items) {
            foreach ($items as $i => $row) {
                $img = $row['image_url'] ?? null;
                if ($img !== null && $img !== '') {
                    continue;
                }
                $stock = $this->stockImageForTitle($row['title']);
                if ($stock !== null) {
                    $feeds[$feedKey][$i]['image_url'] = $stock;
                }
            }
        }

        return $feeds;
    }

    private function extractOgImageFromHtml(string $html): ?string
    {
        $chunk = strlen($html) > 524288 ? substr($html, 0, 524288) : $html;

        $patterns = [
            '/<meta\s[^>]*property=["\']og:image["\'][^>]*content=["\']([^"\']+)["\']/i',
            '/<meta\s[^>]*content=["\']([^"\']+)["\'][^>]*property=["\']og:image["\']/i',
            '/<meta\s[^>]*property=["\']og:image:url["\'][^>]*content=["\']([^"\']+)["\']/i',
            '/<meta\s[^>]*name=["\']twitter:image["\'][^>]*content=["\']([^"\']+)["\']/i',
            '/<meta\s[^>]*name=["\']twitter:image:src["\'][^>]*content=["\']([^"\']+)["\']/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $chunk, $m)) {
                $raw = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($this->isAllowedRemoteImageUrl($raw)) {
                    return $raw;
                }
            }
        }

        return null;
    }

    private function isAllowedRemoteImageUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048) {
            return false;
        }
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        if (! preg_match('#^https?://#i', $url)) {
            return false;
        }

        return true;
    }

    private function stockImageForTitle(string $title): ?string
    {
        $lower = mb_strtolower($title, 'UTF-8');

        if (self::$brandKeywordsLongestFirst === null) {
            $keys = array_keys(self::BRAND_STOCK_IMAGES);
            usort($keys, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            self::$brandKeywordsLongestFirst = $keys;
        }

        foreach (self::$brandKeywordsLongestFirst as $brand) {
            if (str_contains($lower, $brand)) {
                return self::BRAND_STOCK_IMAGES[$brand];
            }
        }

        return null;
    }
}
