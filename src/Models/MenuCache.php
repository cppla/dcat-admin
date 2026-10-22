<?php

namespace Dcat\Admin\Models;

use Dcat\Admin\Admin;
use Illuminate\Support\Facades\Cache;

trait MenuCache
{
    // Separate regenerable menu data from pre-Laravel 13 serialized objects.
    protected $cacheKey = 'dcat-admin-menus-v2-%d-%s';

    /**
     * Get an item from the cache, or execute the given Closure and store the result.
     *
     * @param  \Closure  $builder
     * @return mixed
     */
    protected function remember(\Closure $builder)
    {
        if (! $this->enableCache()) {
            return $builder();
        }

        $nodes = $this->getStore()->remember($this->getCacheKey(), null, function () use ($builder) {
            return $builder()->map(function ($node) {
                $relations = [];
                foreach (['roles', 'permissions'] as $name) {
                    if ($node->relationLoaded($name)) {
                        $relations[$name] = $node->getRelation($name)->map(function ($related) {
                            return [
                                'attributes' => $related->getAttributes(),
                                'pivot' => $related->relationLoaded('pivot')
                                    ? $related->getRelation('pivot')->getAttributes() : null,
                            ];
                        })->all();
                    }
                }

                return ['attributes' => $node->getAttributes(), 'relations' => $relations];
            })->all();
        });

        // The cache contains only arrays and scalars; instantiate model types from
        // the application's relationships, never from class names in cached data.
        return $this->newCollection(array_map(function (array $node) {
            $model = $this->newFromBuilder($node['attributes']);
            foreach (['roles', 'permissions'] as $name) {
                if (isset($node['relations'][$name])) {
                    $relation = $model->{$name}();
                    $related = $relation->getRelated();
                    $models = array_map(function (array $item) use ($related, $relation) {
                        $instance = $related->newFromBuilder($item['attributes']);
                        if (isset($item['pivot'])) {
                            $instance->setRelation('pivot', $relation->newExistingPivot($item['pivot']));
                        }

                        return $instance;
                    }, $node['relations'][$name]);
                    $model->setRelation($name, $related->newCollection($models));
                }
            }

            return $model;
        }, $nodes));
    }

    /**
     * @return bool|void
     */
    public function flushCache()
    {
        if (! $this->enableCache()) {
            return;
        }

        return $this->getStore()->delete($this->getCacheKey());
    }

    /**
     * @return string
     */
    protected function getCacheKey()
    {
        return sprintf($this->cacheKey, (int) static::withPermission(), Admin::app()->getName());
    }

    /**
     * @return bool
     */
    public function enableCache()
    {
        return config('admin.menu.cache.enable');
    }

    /**
     * Get cache store.
     *
     * @return \Illuminate\Contracts\Cache\Repository
     */
    public function getStore()
    {
        return Cache::store(config('admin.menu.cache.store', 'file'));
    }
}
