<?php

namespace Laravolt\Suitable\Columns;

class Text extends Column implements ColumnInterface
{
    public function cell($cell, $collection, $loop)
    {
        return htmlspecialchars((string) data_get($cell, $this->field), ENT_QUOTES);
    }
}
