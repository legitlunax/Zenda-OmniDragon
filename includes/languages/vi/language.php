<?php
// Bundled data catalog. Runtime overrides are applied by Localization\Catalog.
$languageCatalog=json_decode(file_get_contents(__DIR__.'/interface.json'),true,32,JSON_THROW_ON_ERROR);
$lang=array_replace($lang??[], $languageCatalog['legacy']??[]);
unset($languageCatalog);
