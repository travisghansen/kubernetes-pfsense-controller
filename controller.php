<?php

// prevent double logging
ini_set('log_errors', 1);
ini_set('display_errors', 0);

// include autoloader
require_once 'vendor/autoload.php';

// environment variable processing
// unsafe repository so values are available via getenv() (existing env vars are not overwritten)
$dotenv = Dotenv\Dotenv::createUnsafeImmutable(__DIR__);
$dotenv->safeLoad();
$dotenv->required(['PFSENSE_URL', 'PFSENSE_PASSWORD'])->notEmpty();

$pfSenseUsername = (getenv('PFSENSE_USERNAME')) ? getenv('PFSENSE_USERNAME') : 'admin';
$pfSenseInsecure = (strtolower(getenv('PFSENSE_INSECURE')) == 'true') ? true : false;

// kubernetes client
if (getenv('KUBERNETES_SERVICE_HOST')) {
    $config = KubernetesClient\Config::InClusterConfig();
} else {
    $config = KubernetesClient\Config::BuildConfigFromFile();
}
$kubernetesClient = new KubernetesClient\Client($config);

// pfSense client
// https://docs.guzzlephp.org/en/stable/request-options.html
$httpOptions = [
    'auth' => [$pfSenseUsername, getenv('PFSENSE_PASSWORD')],
    'connect_timeout' => 10,
    'timeout' => 120,
    'http_errors' => false,
];

$logHttpOptions = [];
if ($pfSenseInsecure) {
    $httpOptions['verify'] = false;
    $logHttpOptions['verify'] = false;
}

// guzzle uses CURLOPT_CAPATH when verify is a directory and CURLOPT_CAINFO when it is a file
if (getenv('PFSENSE_SSLCAPATH')) {
    $httpOptions['verify'] = getenv('PFSENSE_SSLCAPATH');
    $logHttpOptions['verify'] = $httpOptions['verify'];
}

if (getenv('PFSENSE_SSLCAFILE')) {
    $httpOptions['verify'] = getenv('PFSENSE_SSLCAFILE');
    $logHttpOptions['verify'] = $httpOptions['verify'];
}

if (getenv('PFSENSE_HTTPKEEPALIVE')) {
    $logHttpOptions['keepalive'] = true;
} else {
    $httpOptions['headers'] = ['Connection' => 'close'];
}

if (count($logHttpOptions) > 0) {
    echo 'setting http client options: ' . json_encode($logHttpOptions)."\n";
}

$httpFactory = new GuzzleHttp\Psr7\HttpFactory();
$pfSenseClient = new \KubernetesPfSenseController\XmlRpc\Client(
    getenv('PFSENSE_URL').'/xmlrpc.php',
    new GuzzleHttp\Client($httpOptions),
    $httpFactory,
    $httpFactory
);

// setup controller
if (getenv('CONTROLLER_NAME')) {
    $controllerName = getenv('CONTROLLER_NAME');
} else {
    $controllerName = 'kubernetes-pfsense-controller';
}

if (getenv('CONTROLLER_NAMESPACE')) {
    $controllerNamespace = getenv('CONTROLLER_NAMESPACE');
} else {
    $controllerNamespace = 'kube-system';
}


$options = [
    'configMapNamespace' => $controllerNamespace,
    //'configMapName' => $controllerName.'-controller-config',
    //'storeEnabled' => true,
    'storeNamespace' => $controllerNamespace,
    //'storeName' => $controllerName.'-controller-store',
];

// behavior when a plugin fails to initialize (ie: invalid selector, forbidden): retry (default), exit or throw
$options['pluginInitFailureMode'] = getenv('CONTROLLER_PLUGIN_INIT_FAILURE_MODE') ? strtolower(getenv('CONTROLLER_PLUGIN_INIT_FAILURE_MODE')) : 'retry';

// behavior when updating pfSense fails (ie: unreachable, authentication failure): throw (default) or retry
$options['actionFailureMode'] = getenv('CONTROLLER_ACTION_FAILURE_MODE') ? strtolower(getenv('CONTROLLER_ACTION_FAILURE_MODE')) : 'throw';

// expose the above

$controller = new KubernetesPfSenseController\Controller($controllerName, $kubernetesClient, $options);
$kubernetesClient = $controller->getKubernetesClient();

// register pfSenseClient
$controller->setRegistryItem('pfSenseClient', $pfSenseClient);

// register kubernetes version info
// NOTE: plugins select api paths based on the version, never continue without it
$kubernetesVersionAttempt = 0;
while (true) {
    $kubernetesVersionAttempt++;
    try {
        $kubernetesVersionInfo = $kubernetesClient->request("/version");
        if (is_array($kubernetesVersionInfo) && !empty($kubernetesVersionInfo['major']) && isset($kubernetesVersionInfo['minor']) && $kubernetesVersionInfo['minor'] !== '') {
            break;
        }
        $kubernetesVersionError = is_array($kubernetesVersionInfo) ? ($kubernetesVersionInfo['message'] ?? 'invalid response') : 'invalid response';
    } catch (\Throwable $e) {
        $kubernetesVersionError = $e->getMessage();
    }

    $kubernetesVersionDelay = min(5 * (2 ** min($kubernetesVersionAttempt - 1, 10)), 60);
    $controller->log("failed to get kubernetes version: {$kubernetesVersionError}, retrying in {$kubernetesVersionDelay}s");
    sleep($kubernetesVersionDelay);
}
$controller->setRegistryItem('kubernetesVersionInfo', $kubernetesVersionInfo);

// plugins
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\MetalLB');
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\HAProxyDeclarative');
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\HAProxyIngressProxy');
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\DNSHAProxyIngressProxy');
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\DNSServices');
$controller->registerPlugin('\KubernetesPfSenseController\Plugin\DNSIngresses');

// start
$controller->main();
