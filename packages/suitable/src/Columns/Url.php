<?php

declare(strict_types=1);

namespace Laravolt\Suitable\Columns;

use Laravolt\Suitable\Link;

class Url extends Column implements ColumnInterface
{
    public function cell($cell, $collection, $loop)
    {
        $url = data_get($cell, $this->field);

        $link = Link::to($url);

        return $link === null ? e($url) : sprintf('<a themed href="%s">%s</a>', e($link), e($url));
    }
}
