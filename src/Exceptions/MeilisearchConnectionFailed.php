<?php

namespace Eelcol\LaravelMeilisearch\Exceptions;

/**
 * Meilisearch could not be reached, for example because the host is wrong or the server is down.
 * A time-out throws MeilisearchTimeout instead.
 */
class MeilisearchConnectionFailed extends MeilisearchException
{
    //
}
