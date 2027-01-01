<?php

namespace Notion\Webhooks\Data;

enum ViewUpdatedField: string
{
    case Name = "name";
    case Filter = "filter";
    case Sorts = "sorts";
    case Configuration = "configuration";
}
