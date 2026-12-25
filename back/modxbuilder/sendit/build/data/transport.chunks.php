<?php
/**
 * @var modxBuilder $this
 * @var string $categoryName
 * @var string $namespace
 */
require_once __DIR__ . '/static.content.php';

$chunks = array();

/** @var modCategory $mainCategory */
$mainCategory = $this->modx->getObject('modCategory',array(
    'category' => $categoryName
));

if(!$mainCategory) return $chunks;

/** @var modChunk[] $realChunks */
$realChunks = $mainCategory->getMany('Chunks');

if(!$realChunks) return $chunks;

foreach($realChunks as $realChunk){
    /** @var modChunk $chunk */
    $chunk = $this->modx->newObject('modChunk');
    $chunkData = $realChunk->toArray();
    $chunkData['id'] = 0;
    //TODO remove comment if you want to make your chunks static
    $chunkData['static'] = 1;
    // content — второе имя того же поля: без него fromArray вернул бы копию из БД
    $chunkData['snippet'] = $chunkData['content'] = siStaticContent(MODX_BASE_PATH, $chunkData['static_file'], $chunkData['snippet']);
    $chunk->fromArray($chunkData);
    $chunks[] = $chunk;
}

unset($realChunks,$chunkData);

return $chunks;
