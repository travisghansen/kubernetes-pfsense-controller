# v0.6.1

Released 2026-12-16

- `travisghansen/kubernetes-controller-php` `0.1.18` (the store `ConfigMap` is tracked with a list + watch, like the
  config `ConfigMap`)
- `pfsense-dns-haproxy-ingress-proxy` no longer watches the controller store `ConfigMap` itself (it was unused, changes
  made by `haproxy-ingress-proxy` are detected through its store data; the store `ADDED` / `MODIFIED` log lines are gone)

# v0.6.0

Released 2026-12-16

- **BREAKING:** require php `>=8.3` (docker image now uses php `8.5`)
- **BREAKING:** `pfsense-dns-ingresses` now honors `ingressLabelSelector` / `ingressFieldSelector`, previously they
  were ignored (`serviceLabelSelector` / `serviceFieldSelector` were read instead, no longer the case) and all ingresses
  were watched; ingresses not matching the configured selectors will have their DNS entries removed (see #26)
- update all composer deps to latest
  - `laminas/laminas-xmlrpc` `3.x` (http transport now `guzzlehttp/guzzle` via PSR-18)
  - `vlucas/phpdotenv` `5.x`
  - `travisghansen/kubernetes-client-php` `0.5.4` (kubeconfig `auth-provider` users no longer supported, use an
    exec credential plugin instead; watches failing due to an invalid selector, forbidden, etc are now logged and
    retried with a backoff instead of silently reconnecting in a tight loop) (see #26)
  - `travisghansen/kubernetes-controller-php` `0.1.17`
- `haproxy-declarative` services watch now starts at the `resourceVersion` of the initial list (no duplicate `ADDED`
  events / extra sync at startup)
- fix plugins treating a failed list (ie: invalid selector, forbidden, api unavailable) as an empty cluster which
  removed everything they manage (DNS entries, BGP peers, HAProxy backends); the plugin now fails to initialize with
  the apiserver message (see #26)
- new `CONTROLLER_PLUGIN_INIT_FAILURE_MODE` env var controlling what happens when a plugin fails to initialize:
  `retry` (default, log, load the remaining plugins and retry with backoff), `exit` (log and exit with code `1`) or
  `throw` (behavior of previous versions: silently ignored and the remaining plugins not loaded) (see #26)
- new `CONTROLLER_ACTION_FAILURE_MODE` env var controlling what happens when updating pfSense fails: `throw` (default,
  behavior of previous versions: failed updates are retried every 30s, some errors such as an authentication failure
  exit the process) or `retry` (errors are logged and failed updates retried with backoff, 30s doubling up to 300s)
- fix deletions missed after a watch lost its position (`410 Gone`, failure), ie: a deleted node kept as a BGP peer
  until restart; resources are now re-listed and reconciled before the watch resumes (logged with a summary, ie:
  `resynced nodes from /api/v1/nodes: 0 added, 0 modified, 1 deleted`)
- all plugins now use the client `ListWatch` (list + watch with a cache): watches use `?watch=true` on the list
  endpoint with bookmarks (fewer `410 Gone`), duplicate events are dropped and change detection compares against the
  previous version of the same object
- fix all plugins being re-initialized (full re-sync: FRR, HAProxy, unbound, DHCP reloads) every time the watch of the
  controller `ConfigMap` expired (ie: every 10 minutes) even though the config was unchanged
- retry fetching the kubernetes version at startup (logged, with backoff) instead of continuing without it (which
  selected invalid ingress api paths)
- `PFSENSE_DEBUG` now logs the xmlrpc request/response bodies (http headers are no longer included)
- fix `metallb` plugin with `frr`: neighbor changes were saved to `config.xml` but never applied to the running
  `frr` (newer `frr` packages use an integrated `frr.conf` which `frr_generate_config_bgp()` does not write); now uses
  `frr_generate_config()` like the GUI does
- fix unnecessary DNS syncs (unbound/dnsmasq/DHCP reloads) when resources with the same name exist in multiple
  namespaces (watch updates were compared against the wrong resource) (see #27)
- fix `Undefined array key "ha_acls"` / `"a_actionitems"` warnings in `haproxy-ingress-proxy` when a
  `frontendDefinitionTemplate` does not define acls / actions (see #19)
- fix crash of the `pfsense-dns-*` plugins when the `dnsmasq` / `unbound` section of the pfSense config is empty
- new `multipleIps` option for `pfsense-dns-services` and `pfsense-dns-ingresses` to use all IPs of the
  `loadBalancer` status (ie: dual-stack) instead of only the first (`unbound` only, `dnsmasq` keeps using a single IP)
  (see #27, #28)

# v0.5.14

Released 2023-04-15

- more robust handling of the shared frontend templates

# v0.5.13

Released 2023-02-23

- remove metallb-isms allowing the `metallb` plugin to work with `kube-vip`, `metallb` with crds, etc

# v0.5.12

Released 2023-02-04

- allow multiple frontends with `haproxy-ingress-proxy` (see #17)
- allow setting a template for shared frontends on a per-ingress basis (see #19)
  - shared frontend names are now more unique so old names will be removed and new added

# v0.5.11

Released 2023-01-24

- cleanup deprecation notices

# v0.5.10

Released 2023-01-24

- container deps

# v0.5.9

Released 2023-01-24

- update base container to `php:8.2-cli-alpine`
- build additional platforms for container images
- new env vars to support self-signed ca certs
- bump composer deps
- CI updates

# v0.5.8

Released 2021-09-05

- properly escape regex values in `haproxy-ingress-proxy`

# v0.5.7

Released 2021-09-05

- support wildcard hosts in `haproxy-ingress-proxy`
- support empty hosts in `haproxy-ingress-proxy`
- more stringent acls in `haproxy-ingress-proxy` to follow spec more closely
- support `pathType` in `haproxy-ingress-proxy`

# v0.5.6

Released 2021-09-04

- support for sni based routing in `haproxy-ingress-proxy` when type is `https`
- handle more stringent type checks by php 8

# v0.5.5

Released 2021-08-01

- handle more stringent type checks by php 8

# v0.5.4

Released 2021-08-01

- handle more stringent type checks by php 8

# v0.5.3

Released 2021-08-01

- handle more stringent type checks by php 8

# v0.5.2

Released 2021-08-01

- update deploy assets to use modern `apiVersion`s
- handle more stringent type checks by php 8

# v0.5.1

Released 2021-07-31

- fix faulty null coalescing logic

# v0.5.0

Release 2021-07-31

- support php 8
- bump docker images to use php 8
- replace zend-xmlrpc with laminas-xmlrpc
- support kubernetes 1.22+ (ingresses v1)
- remove all references to `selfLink`
- support pfSense >= 2.5.2 due to updated xmlrcp method signatures [(link)](https://github.com/pfsense/pfsense/commit/4f26f187d8cc5028646e86fbb95ce91552d062c2)
- bump various composer packages

# v0.4.0

Release 2021-05-10

- support multiple hostnames for `pfsense-dns-services`
- bump composer packages
- build a helm chart

# v0.3.3

Released 2020-12-20

- multi-arch docker builds
- move from travis-ci to github actions
- created a corresponding chart repo to install with helm

# v0.3.0

Released 2020-05-21

- introduce annotations on ingresses to support fine-grained control over creating respective DNS/HAProxy assets

# v0.2.0

Released 2020-04-11

- use `->createList()` vs simple `->request()` throughout to support resource types that may have many resources
- fix multi-host issues with `pfsense-dns-haproxy-ingress-proxy` (see #8)
- Allow setting `CONTROLLER_NAME` and `CONTROLLER_NAMESPACE` `env` vars to support multiple deploys and deployments to
alternative namespaces (see #7)
- support the `frr` `bgp-implementation` for `metallb` plugin
- support custom `configMap` for `metallb` plugin
- better logic for `haproxy-declarative` to support service changes including being created **after** the `ConfigMap`
- support service port names (vs port number) in `haproxy-declarative` `ConfigMap`s

# v0.1.9

Released 2019-11-30

- better logic for restarting DNS services
- minor cleanups

# v0.1.8

Released 2019-10-22

- several HAProxy fixes
- introduce env variable `PFSENSE_DEBUG` to log all pfSense xmlrpc traffic
- more robust logging for failure scenarios
- k8s version awareness to prep for deprecations of several API endpoints