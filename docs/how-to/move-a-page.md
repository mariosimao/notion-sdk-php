# Move a page

## Move under another page

```php
<?php

use Notion\Notion;
use Notion\Pages\PageParent;

$token = $_ENV["NOTION_SECRET"];
$notion = Notion::create($token);

$pageId = "c986d7b0-7051-4f18-b165-cc0b9503ffc2";
$newParent = PageParent::page("f336d0bc-b841-465b-8045-024475c079dd");

$page = $notion->pages()->move($pageId, $newParent);
```

## Move into a data source

```php
<?php

use Notion\Notion;
use Notion\Pages\PageParent;

$token = $_ENV["NOTION_SECRET"];
$notion = Notion::create($token);

$pageId = "c986d7b0-7051-4f18-b165-cc0b9503ffc2";
$newParent = PageParent::dataSource("1c7b35e6-e67f-8096-bf3f-000ba938459e");

$page = $notion->pages()->move($pageId, $newParent);
```
