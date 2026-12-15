<?php

namespace THM\Organizer\Helpers;

interface Routable
{
    /**
     * Prepares URLs by validating and completing the URL parameters.
     * @param array $query associative URL arguments
     * @return  array
     */
    public static function preprocess(array $query): array;

    /**
     * Build method for URLs.
     * @param array  &$query associative URL arguments
     * @return  array
     */
    public static function build(array &$query): array;

    /**
     * Parse method for URLs.
     * @param array  &$segments pieces of the URL to resolve
     * @return  array
     */
    public static function parse(array &$segments): array;
}