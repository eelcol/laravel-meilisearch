<?php

namespace Eelcol\LaravelMeilisearch\Connector\Support\Concerns;

use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use Eelcol\LaravelMeilisearch\Exceptions\OrWhereTopLevelNotSupported;
use InvalidArgumentException;

/**
 * Filter operators beyond the basic comparisons,
 * see https://www.meilisearch.com/docs/learn/filtering_and_sorting/filter_expression_reference
 */
trait HasAdvancedFilters
{
    /**
     * Documents where the attribute starts with the given value. Meilisearch 1.17+.
     */
    public function whereStartsWith(string $column, string $value): self
    {
        return $this->where($column, 'STARTS WITH', $value);
    }

    /**
     * Documents where the attribute does not start with the given value. Meilisearch 1.17+.
     */
    public function whereNotStartsWith(string $column, string $value): self
    {
        return $this->where($column, 'NOT STARTS WITH', $value);
    }

    /**
     * Documents that contain the attribute, with any value (also null or empty).
     */
    public function whereExists(string $column): self
    {
        return $this->where($column, 'EXISTS');
    }

    public function whereNotExists(string $column): self
    {
        return $this->where($column, 'NOT EXISTS');
    }

    /**
     * Documents where the attribute is between two values, inclusive.
     * Numbers work on every version, strings (like dates) since Meilisearch 1.15.
     */
    public function whereBetween(string $column, array $values): self
    {
        if (count($values) !== 2) {
            throw new InvalidArgumentException('whereBetween() expects exactly two values');
        }

        return $this->where($column, 'TO', array_values($values));
    }

    /**
     * Add a filter expression as is. You are responsible for quoting and escaping values.
     */
    public function whereRaw(string $expression): self
    {
        $this->wheres[] = [
            'raw' => $expression,
            'boolean' => 'AND',
        ];

        return $this;
    }

    public function orWhereRaw(string $expression): self
    {
        if (!$this->isInsideWhereClosure()) {
            throw new OrWhereTopLevelNotSupported();
        }

        $this->whereRaw($expression);
        $this->wheres[array_key_last($this->wheres)]['boolean'] = 'OR';

        return $this;
    }

    /**
     * Documents where the attribute contains these whole words, in this order and next to each other.
     * "mini" does not match "minimax". Needs text filters on the attribute, see the readme.
     */
    public function whereHasWords(string $column, string $words): self
    {
        return $this->addTextFilter(TextFilters::WORDS, $column, $words, false);
    }

    /**
     * Documents where the attribute does not contain these whole words next to each other.
     */
    public function whereDoesntHaveWords(string $column, string $words): self
    {
        return $this->addTextFilter(TextFilters::WORDS, $column, $words, true);
    }

    /**
     * Documents where a word in the attribute contains the given text, like SQL LIKE '%text%'
     * within a word: "1000xm" matches "WH-1000XM5". With several words, every word must be found.
     * Needs text filters on the attribute, see the readme.
     */
    public function whereContains(string $column, string $text): self
    {
        return $this->addTextFilter(TextFilters::CONTAINS, $column, $text, false);
    }

    /**
     * Documents where no word in the attribute contains the given text:
     * whereDoesntContain('title', 'melk') also leaves out "melkopschuimer".
     * With several words, documents that contain all of them are left out.
     */
    public function whereDoesntContain(string $column, string $text): self
    {
        return $this->addTextFilter(TextFilters::CONTAINS, $column, $text, true);
    }

    protected function addTextFilter(string $type, string $column, string $value, bool $negate): self
    {
        if (empty(TextFilters::tokenize($value))) {
            throw new InvalidArgumentException("The text for a text filter on '{$column}' contains no words");
        }

        $this->wheres[] = [
            'text_filter' => $type,
            'column' => $column,
            'value' => $value,
            'negate' => $negate,
            'boolean' => 'AND',
        ];

        return $this;
    }

    /**
     * Documents within a radius (in meters) of a point. Needs `_geo` to be filterable.
     */
    public function whereGeoRadius(float $lat, float $lng, int $meters): self
    {
        return $this->whereRaw(sprintf(
            '_geoRadius(%s, %s, %d)',
            self::geoNumber($lat),
            self::geoNumber($lng),
            $meters
        ));
    }

    /**
     * Documents within a rectangle, given by its top right and bottom left corners as [lat, lng].
     */
    public function whereGeoBoundingBox(array $topRight, array $bottomLeft): self
    {
        return $this->whereRaw(sprintf(
            '_geoBoundingBox(%s, %s)',
            self::geoPoint($topRight),
            self::geoPoint($bottomLeft)
        ));
    }

    /**
     * Documents within a polygon of at least three [lat, lng] points.
     * Needs `_geojson` to be filterable. Meilisearch 1.22+.
     */
    public function whereGeoPolygon(array $points): self
    {
        if (count($points) < 3) {
            throw new InvalidArgumentException('A polygon needs at least three points');
        }

        return $this->whereRaw('_geoPolygon(' . implode(', ', array_map(fn ($point) => self::geoPoint($point), $points)) . ')');
    }

    /**
     * Sort by distance to a point. Needs `_geo` to be sortable.
     * Every hit gets a `_geoDistance` in meters.
     */
    public function orderByGeoDistance(float $lat, float $lng, string $order = 'asc'): self
    {
        return $this->orderBy(sprintf('_geoPoint(%s, %s)', self::geoNumber($lat), self::geoNumber($lng)), $order);
    }

    protected static function geoPoint(array $point): string
    {
        if (count($point) !== 2) {
            throw new InvalidArgumentException('A geo point is an array of [latitude, longitude]');
        }

        [$lat, $lng] = array_values($point);

        return '[' . self::geoNumber((float) $lat) . ', ' . self::geoNumber((float) $lng) . ']';
    }

    protected static function geoNumber(float $number): string
    {
        $formatted = rtrim(rtrim(sprintf('%.10F', $number), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }
}
