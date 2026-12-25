<?php
/**
 * @var modxBuilder $this
 * @var string $categoryName
 * @var string $namespace
 */
require_once __DIR__ . '/static.content.php';

$snippets = array();

/** @var modCategory $mainCategory */
$mainCategory = $this->modx->getObject('modCategory',array(
    'category' => $categoryName
));

if(!$mainCategory) return $snippets;

/** @var modSnippet[] $realSnippets */
$realSnippets = $mainCategory->getMany('Snippets');

if(!$realSnippets) return $snippets;

foreach($realSnippets as $realSnippet){
    /** @var modSnippet $snippet */
    $snippet = $this->modx->newObject('modSnippet');
    $snippetData = $realSnippet->toArray();
    $snippetData['id'] = 0;
    //TODO remove comment if you want to make your snippets static
    $snippetData['static'] = 1;
    // content — второе имя того же поля: без него fromArray вернул бы копию из БД
    $snippetData['snippet'] = $snippetData['content'] = siStaticContent(MODX_BASE_PATH, $snippetData['static_file'], $snippetData['snippet']);
    $snippet->fromArray($snippetData);
    $snippets[] = $snippet;
}

unset($realSnippets,$snippetData);

return $snippets;
