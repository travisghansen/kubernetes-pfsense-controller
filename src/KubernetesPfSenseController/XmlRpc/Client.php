<?php

namespace KubernetesPfSenseController\XmlRpc;

/**
 * XmlRpc Client for communication with pfSense
 * Class Client
 * @package KubernetesPfSenseController\XmlRpc
 */
class Client
{
    /**
     * underlying xmlrpc client (final in laminas-xmlrpc 3.x so it is wrapped instead of extended)
     *
     * @var \Laminas\XmlRpc\Client
     */
    private $client;

    /**
     * pfSense version data
     *
     * @var array
     */
    private $pfSenseHostFirmwareVersion = [];

    private $pfSenseHostFirmwareVersionRefreshTime = 0;
    private $pfSenseHostFirmwareVersionRefreshInterval = 300;

    public function __construct(
        string $serverAddress,
        \Psr\Http\Client\ClientInterface $httpClient,
        \Psr\Http\Message\RequestFactoryInterface $requestFactory,
        \Psr\Http\Message\StreamFactoryInterface $streamFactory
    ) {
        $this->client = new \Laminas\XmlRpc\Client($serverAddress, $httpClient, $requestFactory, $streamFactory);
    }

    /**
     * underlying laminas xmlrpc client
     *
     * @return \Laminas\XmlRpc\Client
     */
    public function getXmlRpcClient()
    {
        return $this->client;
    }

    public function updatePfSenseVersionInfo()
    {
        // NOTE: before version 2.5.2 the second 'timeout' parameter below was not present, including it in older versions still seems to work however
        $this->pfSenseHostFirmwareVersion = $this->call('pfsense.host_firmware_version', [1, 60]);
        $this->pfSenseHostFirmwareVersionRefreshTime = time();
    }

    public function getPfSenseVersion()
    {
        if (empty($this->pfSenseHostFirmwareVersion) || time() > ($this->pfSenseHostFirmwareVersionRefreshTime + $this->pfSenseHostFirmwareVersionRefreshInterval)) {
            $this->updatePfSenseVersionInfo();
        }

        $version = $this->pfSenseHostFirmwareVersion['firmware']['version'];
        return substr($version, 0, strpos($version, "-"));
    }

    public function getPfSenseVersionMajor()
    {
        $version = $this->getPfSenseVersion();
        return explode('.', $version)[0];
    }

    public function getPfSenseVersionMinor()
    {
        $version = $this->getPfSenseVersion();
        return explode('.', $version)[1];
    }

    public function getPfSenseVersionPatch()
    {
        $version = $this->getPfSenseVersion();
        return explode('.', $version)[2];
    }

    public function call($method, $params = []): mixed
    {
        try {
            return $this->client->call($method, $params);
        } finally {
            if (getenv('PFSENSE_DEBUG')) {
                $req = $this->client->getLastRequest();
                $res = $this->client->getLastResponse();

                $this->log('###################### START XMLRPC LOG ##########################');
                echo ($req ? $req->saveXml() : '').PHP_EOL.PHP_EOL.($res ? $res->saveXml() : '');
                echo "\n";
                $this->log('######################## END XMLRPC LOG ##########################');
            }
        }
    }

    public function log($message)
    {
        echo date("c").' '.$message."\n";
    }
}
