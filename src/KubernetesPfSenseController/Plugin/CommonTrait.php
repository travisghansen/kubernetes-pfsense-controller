<?php

namespace KubernetesPfSenseController\Plugin;

use KubernetesClient\Client;

/**
 * Used by the plugins to provide standard set of features
 *
 * Trait CommonTrait
 * @package KubernetesPfSenseController\Plugin
 */
trait CommonTrait
{
    /**
     * Initial list into state followed by a watch keeping it up to date (see \KubernetesClient\ListWatch)
     *
     * - a failed list (ie: invalid selector, forbidden, api unavailable) throws, it is never treated as an empty one
     *   (plugins would remove everything they manage)
     * - $this->state[$stateKey] mirrors the ListWatch cache and is updated before $callback is invoked
     * - if the watch loses its position (410 Gone, failure response) the resources are re-listed and the differences
     *   are delivered to $callback as events, so deletions which happened in the meantime are not missed
     *
     * @param $stateKey
     * @param $endpoint list endpoint, ie: /api/v1/nodes
     * @param array $params ie: labelSelector, fieldSelector
     * @param \Closure $callback function ($event, $listWatch), $event['oldObject'] is set for MODIFIED / DELETED
     * @throws \Exception
     */
    protected function listAndWatch($stateKey, $endpoint, $params, \Closure $callback)
    {
        $listWatch = $this->getController()->getKubernetesClient()->createListWatch($endpoint, $params, function ($event, $listWatch) use ($stateKey, $callback) {
            $this->state[$stateKey] = $listWatch->getItems();
            $callback($event, $listWatch);
        });
        $listWatch->setResyncCallback(function ($summary, $listWatch) use ($stateKey, $endpoint) {
            $this->log("resynced {$stateKey} from {$endpoint}: {$summary['added']} added, {$summary['modified']} modified, {$summary['deleted']} deleted");
        });

        $this->state[$stateKey] = $listWatch->list();
        $this->addWatch($listWatch->getWatch());
    }

    /**
     * Watch callback helper
     *
     * @param $stateKey
     * @param array $options
     * @return \Closure
     */
    private function getNodeWatchCallback($stateKey, $options = [])
    {
        return function ($event, $listWatch) use ($stateKey, $options) {
            if (isset($options['log']) && $options['log']) {
                $this->logEvent($event);
            }

            if (!isset($options['trigger']) || $options['trigger'] !== false) {
                $trigger = true;
            } else {
                $trigger = false;
            }

            switch ($event['type']) {
                case 'ADDED':
                case 'DELETED':
                    if ($trigger) {
                        $this->delayedAction();
                    }
                    break;
                case 'MODIFIED':
                    $nodeIp = KubernetesUtils::getNodeIp($event['object']);
                    $oldNodeIp = KubernetesUtils::getNodeIp($event['oldObject']);

                    if ($oldNodeIp != $nodeIp) {
                        $this->log("NodeIP Address Changed - NewIp: {$nodeIp}, OldIP: {$oldNodeIp}");
                        if ($trigger) {
                            $this->delayedAction();
                        }
                    }
                    break;
            }
        };
    }

    /**
     * Watch callback helper
     *
     * @param $stateKey
     * @param array $options
     * @return \Closure
     */
    private function getWatchCallback($stateKey, $options = [])
    {
        return function ($event, $watch) use ($stateKey, $options) {
            if (isset($options['log']) && $options['log']) {
                $this->logEvent($event);
            }

            if (!isset($options['trigger']) || $options['trigger'] !== false) {
                $trigger = true;
            } else {
                $trigger = false;
            }

            if (!$trigger) {
                return;
            }

            $item = $event['object'];
            // NOTE: null for ADDED and DELETED
            $oldItem = ($event['type'] == 'MODIFIED') ? ($event['oldObject'] ?? null) : null;

            $shouldTriggerFromWatchUpdate = true;
            /**
             * NOTE: usage of $stateKey and $options here allows 'outside' user to set arbitrary data that
             * can be used for correlation purposes etc
             */
            if (method_exists($this, 'shouldTriggerFromWatchUpdate')) {
                $shouldTriggerFromWatchUpdate = $this->shouldTriggerFromWatchUpdate($event, $oldItem, $item, $stateKey, $options);
            }
            if ($shouldTriggerFromWatchUpdate) {
                $this->delayedAction();
            }
        };
    }

    /**
     * Get a set of identifying information to bind managed resources by the controller to resources in the cluster
     *
     * @param $resource
     * @return array
     */
    protected function getKubernetesResourceDetails($resource)
    {
        $apiVersion = KubernetesUtils::getResourceApiVersion($resource);
        $kind = KubernetesUtils::getResourceKind($resource);
        $name = KubernetesUtils::getResourceName($resource);
        $namespace = KubernetesUtils::getResourceNamespace($resource);

        $values = [
            //'apiVersion' => $apiVersion,
            //'kind' => $kind,
            'name' => $name,
        ];

        if (!empty($namespace)) {
            $values['namespace'] = $namespace;
        }

        return $values;
    }
}
