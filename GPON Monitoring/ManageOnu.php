<?php

namespace App\Actions\Internet;

use App\Jobs\Action;
use App\Protocols\Telnet;
use App\Protocols\GenieAcs;
use App\Protocols\Smartolt;
use Illuminate\Support\Str;
use App\Protocols\OltFacade;
use MongoDB\BSON\UTCDateTime;
use App\Actions\Backbone\OltCreated;
use Illuminate\Support\Facades\Cache;

class ManageOnu extends Action
{
    //public $timeout = 180;
    private $timeout = 10000000;
    private $retry = 2;

     public $oid = [
        'uptime' => ".1.3.6.1.2.1.1.3.0",
        'oltname' => ".1.3.6.1.2.1.1.5.0",
        'oltversion' => ".1.3.6.1.2.1.47.1.1.1.1.10.6749340",
        'modules' => ".1.3.6.1.4.1.2011.2.6.7.1.1.2.1.7",
        'ports' => "1.3.6.1.4.1.2011.6.3.3.3.1.3.0",
        'slotnr' => ".1.3.6.1.4.1.2011.6.3.3.2.1.1",
        'serialnr' => "1.3.6.1.4.1.2011.6.3.3.2.1.11",
        'moduledescription' => ".1.3.6.1.4.1.2011.6.3.3.2.1.5",
        'modulenames' => ".1.3.6.1.4.1.2011.6.3.3.2.1.21",
        'onlinestatus' => ".1.3.6.1.4.1.2011.2.6.7.1.1.2.1.8",
        'processorstatus' => ".1.3.6.1.4.1.2011.6.3.3.2.1.6",
        'ifalias' => "1.3.6.1.2.1.31.1.1.1.18",
        'pondescription' => ".1.3.6.1.2.1.31.1.1.1.1",
        'adminstatus' => ".1.3.6.1.2.1.2.2.1.7",
        'ponstatus' => "1.3.6.1.2.1.2.2.1.8",
        'ONU_QTY_IN_INTERFACE' => ".1.3.6.1.4.1.2011.6.128.1.1.2.21.1.16", // 16.4194312192 = INTEGER: 6
        'txpower' => ".1.3.6.1.4.1.2011.6.128.1.1.2.23.1.4",
        'rangemin' => "1.3.6.1.4.1.2011.6.128.1.1.2.21.1.1",
        'rangemax' => ".1.3.6.1.4.1.2011.6.128.1.1.2.21.1.2",
        'ponuptime' => ".1.3.6.1.2.1.2.2.1.9",
        'ifdescr' => "1.3.6.1.2.1.2.2.1.2",
        'iftype' => "1.3.6.1.2.1.2.2.1.3",
        'uplinkmtu' => ".1.3.6.1.2.1.2.2.1.4",
        'vlans' => ".1.3.6.1.4.1.2011.5.6.1.1.1.2",
        'uplinktype' => ".1.3.6.1.4.1.2011.5.14.1.4.1.5",

    ];

    private $response;
    private $methods = [
        'readRunningConfig' => 'readRunningConfig',
        'readSWInfo' => 'readSWInfo',
        'readLiveTraffic' => 'readLiveTraffic',
        'readStatus' => 'readStatus',
        'readStatusOnly' => 'readStatusOnly',
        'readlivesignal' => 'readLiveSignal',
        'readAll' => 'readAll',
        'readOnuSnmp' => 'readOnuSnmp',
        'createServicePort' => 'createServicePort',
        'modifyServicePort' => 'modifyServicePort',
        'updateVlanAndEth' => 'updateVlanAndEth',
        'addWanConnection' => 'addWanConnection',
        'addInternetConfig' => 'addInternetConfig',
        'provisionVoice' => 'provisionVoice',
        'unprovisionVoice' => 'unprovisionVoice',
        'modifyOnt' => 'modifyOnt',
        'modifyOntLineProfile' => 'modifyOntLineProfile',
        'modifyOntServiceName' => 'modifyOntServiceName',
        'getServiceProfileNames' => 'getServiceProfileNames',
        'getLineProfileNames' => 'getLineProfileNames',
        'deactivateOnt' => 'deactivateOnt',
        'activateOnt' => 'activateOnt',
        'removeServicePort' => 'removeServicePort',
        'syncServicePort' => 'syncServicePort',
        'displayWanInfo' => 'displayWanInfo',
        'provision' => 'provision',
        'unprovision' => 'unprovision',
        'updateService' => 'updateService',
        'reboot' => 'reboot',
        'factoryReset' => 'factoryReset',
        'enableCatv' => 'enableCatv',
        'disableCatv' => 'disableCatv',
        'syncCatv' => 'syncCatv',
        'resync' => 'resync',
        'sendAcsRequest' => 'sendAcsRequest',
        'getWifiSSID' => 'getWifiSSID',
        'getWifiPass' => 'getWifiPass',
        'setWifiSSID' => 'setWifiSSID',
        'setWifiPass' => 'setWifiPass',
        'updateVlan' => 'updateVlan',
        'configHybridEthPort' => 'configHybridEthPort',
        'changeMode' => 'changeMode',
        'readOnuServicePort' => 'readOnuServicePort',
        'readServicePort' => 'readServicePort',
        'getFreeOnuIndex' => 'getFreeOnuIndex',
        'hwSlotTable' => 'hwSlotTable',
        'configurePolicyRouteProfile' => 'configurePolicyRouteProfile',
        'syncOnuSmartOlt' => 'syncOnuSmartOlt',
        'enableOnu' => 'enableOnu',
        'disableOnu' => 'disableOnu',
        'getStatus' => 'getStatus',
        'adminState' => 'adminState',
        'onuCatvStatus' => 'onuCatvStatus',
        'onuSignal' => 'onuSignal',
        'onuDetails' => 'onuDetails',
        'onuFullStatus' => 'onuFullStatus',
        'runningConfig' => 'runningConfig',
        'getCompatibility' => 'getCompatibility',
        'configureTr069' => 'configureTr069',
    ];

    /**
     * @var \App\AppModel|null
     */
    public $model;
    /**
     * @var \App\AppModel|null
     */
    public $olt;
    public $action;
    public $data;

    protected $host;
    protected $telnetport;
    protected $username;
    protected $password;
    protected $snmpport;
    protected $readCommunity;
    protected $writeCommunity;

    /**
     * Create a new action instance.
     *
     * @return void
     */
    public function __construct($model, $action, $data = [])
    {
        $this->model = $model;
        $this->action = $action;
        $this->data = $data;
        $this->setDocument("internet/onu", $model);
        try {
            snmp_read_mib(storage_path('storage/mibs/HUAWEI-XPON-MIB.mib'));
        } catch(\Throwable $e) {}
    }

    /**
     * Execute the action.
     *
     * @return void
     */
    public function handle()
    {
        $this->model = $this->findOrFail("internet/onu", $this->model);


        abort_if(!isset($this->methods[$this->action]), 422, 'Method not found!');

        if(! in_array($this->action, ['provision', 'syncOnuSmartOlt', 'enableOnu', 'disableOnu', 'readlivesignal', 'readOnuSnmp', 'getCompatibility', 'reboot', 'factoryReset'])) {
            $olt = $this->model->getLoadedRelation('olt', true);
            abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");
            $this->olt = $olt;

            $this->setupCredentials();
        }
        try {
            $this->response = call_user_func(array($this, $this->methods[$this->action]));
        } catch (\Throwable $e) {
            logTelnet($this->action, $e->getMessage(), $this->olt ?? null, $this->model);
            throw $e;
        }
    }

    public function setupCredentials()
    {
        $this->host = $this->olt->olt_ip;
        $this->telnetport = $this->olt->telnet_port;
        $this->username = $this->olt->telnet_username;
        $this->password = $this->olt->telnet_password;
        $this->snmpport = $this->olt->snmp_port;
        $this->readCommunity = $this->olt->snmp_readonly_community;
        $this->writeCommunity = $this->olt->snmp_readwrite_community;
    }

    protected function getAlbismartProfiles($service, $isPppoe)
    {
        $identifier = $service->id;
        if($isPppoe) $identifier = "default";
        $downloadIndex = null;
        $uploadIndex = null;
        $trafficProfiles = $this->olt->configurations['trafficProfiles'] ?? [];
        foreach ($trafficProfiles as $value) {
            if($value['service']['value'] == $identifier) {
                $downloadIndex = $value['downloadIndex'];
                $uploadIndex = $value['uploadIndex'];
            }
        }

        return [$downloadIndex, $uploadIndex];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  \App\AppModel|null $service
     * @param  int
     * @return array
     */
    protected function getSelectedTraficTable($huawei, $service = null, $vlanID = null)
    {
        $dlSelected = null;
        $ulSelected = null;

        if (! empty($this->data['downloadName']) || ! empty($this->data['uploadName'])) {

            $table = collect($huawei->getIpTrafficTable());

            if (! empty($this->data['downloadName'])) {
                $dlSelected = $table->firstWhere('name', $this->data['downloadName']);
            }

            if (! empty($this->data['uploadName'])) {
                $ulSelected = $table->firstWhere('name', $this->data['uploadName']);
            }
        }

        if (! empty($vlanID)) {
            $defaultVlanDownload = null;
            $defaultVlanUpload = null;
            $vlans = $this->olt->configurations['vlan'] ?? [];
            foreach ($vlans as $vValue) {
                if($vValue['index'] == $vlanID) {
                    $defaultVlanDownload = $vValue['download'] ?? null;
                    $defaultVlanUpload = $vValue['upload'] ?? null;
                    break;
                }
            }

            [$defaultVlanDownload, $defaultVlanUpload] = $this->getIpTrafficTableForVlan($huawei, $vlanID, $defaultVlanDownload, $defaultVlanUpload);
            $dlSelected = $defaultVlanDownload ?: $dlSelected;
            $ulSelected = $defaultVlanUpload ?: $ulSelected;
        }


        if (empty($dlSelected) || empty($ulSelected)) {
            $tableSelected = $this->getIpTrafficTable($huawei, $service);
            if (empty($dlSelected)) $dlSelected = $tableSelected['download'];
            if (empty($ulSelected)) $ulSelected = $tableSelected['upload'];
        }

        return [$dlSelected, $ulSelected];
    }
    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  \App\AppModel|null $service
     *
     * @return array
     */
    public function getIpTrafficTable($huawei, $service = null)
    {
        $service = $service ?: $this->getService();

        $ipTrafficTable = $this->olt['configurations']['ipTrafficTable'] ?? [];

        // if (requestFor()->id != '63c54151e7cf4a19887fa249' && requestFor()->id != '6463f54ae7cf4a5ba170271d') {
        //     return $ipTrafficTable[0];
        // }


        $table = collect($ipTrafficTable)->firstWhere('service_id', $service->id);

        if (empty($table)) {
            $name = strtoupper(trim(Str::limit($service->name, 20, '')));
            $name = $service->index . '-' . Str::of($name)->slug('-');

            $currentStats = $service['integrations']['internet']['configs']['default'] ?? [];
            $downloadRate = $currentStats['downloadRate'] ?? 0;
            $downloadRate = (int)($downloadRate / 1000);
            $uploadRate = $currentStats['uploadRate'] ?? 0;
            $uploadRate = (int)($uploadRate / 1000);

            try {
                $table = ['service_id' => $service->id];
                $table['download'] = $huawei->createOneIpTrafficTable(
                    $name . '-DL',
                    $downloadRate,
                    $downloadRate,
                    $downloadRate,
                    $downloadRate
                );
                $table['upload'] = $huawei->createOneIpTrafficTable(
                    $name . '-UL',
                    $uploadRate,
                    $uploadRate,
                    $uploadRate,
                    $uploadRate
                );
            } catch (\Throwable $th) {
                report($th);
                $table = null;
            }

            if (! empty($table)) {
                $ipTrafficTable = $this->olt['configurations']['ipTrafficTable'] ?? [];
                $ipTrafficTable[] = $table;
                $this->olt->fill(['configurations.ipTrafficTable' => $ipTrafficTable])->saveQuietly();
            }
        }

        return $table ?: $ipTrafficTable[0];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  int $vlanID
     * @param  int $downloadRate
     * @param  int $uploadRate
     *
     * @return void
     */
    public function getIpTrafficTableForVlan($huawei, $vlanID, $downloadRate, $uploadRate)
    {
        if (empty($downloadRate) || empty($uploadRate)) {
            return [null, null];
        }

        $ipTrafficTable = $this->olt['configurations']['ipTrafficTable'] ?? [];

        $table = collect($ipTrafficTable)->firstWhere('service_id', "defaultvlan-{$vlanID}");

        if (empty($table)) {
            $name = "defaultvlan-{$vlanID}";


            $downloadRate = (int)($downloadRate / 1000);
            $uploadRate = (int)($uploadRate / 1000);

            try {
                $table = ['service_id' => "defaultvlan-{$vlanID}"];
                $table['download'] = $huawei->createOneIpTrafficTable(
                    $name . '-DL',
                    $downloadRate,
                    $downloadRate,
                    $downloadRate,
                    $downloadRate
                );
                $table['upload'] = $huawei->createOneIpTrafficTable(
                    $name . '-UL',
                    $uploadRate,
                    $uploadRate,
                    $uploadRate,
                    $uploadRate
                );
            } catch (\Throwable $th) {
                report($th);
                $table = [null, null];
            }

            if (! empty($table)) {
                $ipTrafficTable = $this->olt['configurations']['ipTrafficTable'] ?? [];
                $ipTrafficTable[] = $table;
                $this->olt->fill(['configurations.ipTrafficTable' => $ipTrafficTable])->saveQuietly();
            }
        }

        return [$table['download'] ?? null, $table['upload'] ?? null];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  string $service_type
     * @param  int $interfaceindex
     * @param  int $ontId
     * @param  int $vlanID
     * @param  int $download
     * @param  int $upload
     * @param  int $gemport
     *
     * @return array
     */
    public function createServicePortForVlan($huawei, $service_type, $interfaceindex, $ontId, $vlanID, $download, $upload, $gemport = 1)
    {
        $vlans = $this->olt->configurations['vlan'] ?? [];
        abort_if(
            ! empty($vlanID) && ! collect($vlans)->firstWhere('index', $vlanID),
            422,
            "This VLAN [{$vlanID}] does not exist in the OLT. Please go to the OLT -> Manage -> VLANS -> Add the VLAN in order to be able to assign it to this ONU."
        );
        $defaultVlanDownload = null;
        $defaultVlanUpload = null;

        foreach ($vlans as $vValue) {
            if($vValue['index'] == $vlanID) {
                $defaultVlanDownload = $vValue['download'] ?? null;
                $defaultVlanUpload = $vValue['upload'] ?? null;
                break;
            }
        }

        [$defaultVlanDownload, $defaultVlanUpload] = $this->getIpTrafficTableForVlan($huawei, $vlanID, $defaultVlanDownload, $defaultVlanUpload);
        $dlSelected = $defaultVlanDownload ?: $download;
        $ulSelected = $defaultVlanUpload ?: $upload;
        $service_port = $huawei->createServicePort($interfaceindex, $ontId, $vlanID, $dlSelected['index'], $ulSelected['index'], $gemport);
        return [
            'vlan' => $vlanID,
            'service_port' => $service_port,
            'service_type' => $service_type,
            'service_port_download' => $dlSelected['name'],
            'service_port_upload' => $ulSelected['name']
        ];
    }

    /**
     * @param  \App\Protocols\OltFacade $huawei
     * @param  int $service_port
     * @param  int $vlanID
     * @param  int $download
     * @param  int $upload
     *
     * @return void
     */
    public function updateServicePortForVlan($huawei, $service_port, $vlanID, $download, $upload)
    {
        $defaultVlanDownload = null;
        $defaultVlanUpload = null;
        $vlans = $this->olt->configurations['vlan'] ?? [];
        foreach ($vlans as $vValue) {
            if($vValue['index'] == $vlanID) {
                $defaultVlanDownload = $vValue['download'] ?? null;
                $defaultVlanUpload = $vValue['upload'] ?? null;
                break;
            }
        }

        [$defaultVlanDownload, $defaultVlanUpload] = $this->getIpTrafficTableForVlan($huawei, $vlanID, $defaultVlanDownload, $defaultVlanUpload);
        $dlSelected = $defaultVlanDownload ?: $download;
        $ulSelected = $defaultVlanUpload ?: $upload;
        $huawei->updateServicePort($service_port, $dlSelected['index'], $ulSelected['index']);

        return [$dlSelected, $ulSelected];
    }

    /**
     * @return \App\AppModel
     */
    protected function getService()
    {
        $subscription = $this->model->getLoadedRelation("subscription", true);
        abort_if(empty($subscription), 422, "Subscription not found!");

        $service = model("crm/services")->find($subscription->content[0]['snapshot']['id'] ?? null);
        abort_if(empty($service), 422, "Service not found!");

        return $service;
    }

    protected function getOnuType($product)
    {
        $data = [];
        $onuTypes = $this->olt->configurations['srvProfileOnt'] ?? [];
        foreach ($onuTypes as $value) {
            if($value['model'] == $product->model) {
                $data = $value;
            }
        }

        return $data;
    }

    protected function getFreeOnuIndex()
    {
        $host = $this->host.":".$this->snmpport;

        $interfaceindex = $this->model->interfaceindex;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        try {
            $interfaceOnuIndexes = snmp2_real_walk($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.$interfaceindex");
        } catch (\Throwable $e) {
            if(Str::contains($e->getMessage(), "No Such Instance currently exists at this OID")) {
                $freeIndex = 0;
            } else {
                abort(422, "Could not get a free onu index from OLT: {$this->olt->id}, Interfaceindex: $interfaceindex !");
            }
        }

        $existingOnus = [];
        $indexes = [];
        foreach ($interfaceOnuIndexes ?? [] as $key => $value) {
            $indexes[] = $this->arrayLastElement($key);

            $existingOnus[] = normalizeSnmp($value);
        }

        for ($i=0; $i < 500; $i++) {
            if(in_array($i, $indexes)) continue;

            $freeIndex = $i;
            break;
        }

        abort_if(in_array($this->model->sn, $existingOnus), 422, "This ONU already is provisioned!");

        abort_if(!isset($freeIndex), 422, "Couldn't find a free slot for ONU! ONU: {$this->model->sn}");

        abort_if($freeIndex > 127, 422, "Please connect to any other port, there are no slots available! ONU: {$this->model->sn}");

        return $freeIndex;
    }

    protected function reboot()
    {
        return (new OltFacade($this->model, $this->olt))->reboot($this->model);
    }

    protected function factoryReset()
    {
        return (new OltFacade($this->model, $this->olt))->factoryReset($this->model);
    }

	protected function enableCatv()
	{
		$this->model = $this->model->fresh();
		logTelnet("enableCatv", null, $this->olt, $this->model);

		$facade = new OltFacade($this->model, $this->olt);

		// ================== Z T E ==================
		if ($facade->type === 'zte') {
			try {
				$facade->enableCatv($this->model);
			} catch (\Throwable $e) {
				abort(422, "Could not enable CATV on ZTE: " . $e->getMessage());
			}

			$this->model->fill(['catvstatus' => 1])->saveRelations();
			return true;
		}

		// ================== H U A W E I ==================
		$host = $this->host . ":" . $this->snmpport;

		$onuindex       = $this->model->onuindex;
		$interfaceindex = $this->model->interfaceindex;

		if (!isset($onuindex) || empty($interfaceindex)) {
			[$interfaceindex, $onuindex] = $this->getOnuIndexes();
		}

		try {
			snmp2_set(
				$host,
				$this->writeCommunity,
				"1.3.6.1.4.1.2011.6.128.1.1.2.63.1.2.$interfaceindex.$onuindex.1",
				"i",
				1
			);
		} catch (\Throwable $e) {
			abort(422, "Could not enable CATV on Huawei!");
		}

		$this->model->fill(['catvstatus' => 1])->saveRelations();
		return true;
	}

	protected function disableCatv()
	{
		$this->model = $this->model->fresh();
		logTelnet("disableCatv", null, $this->olt, $this->model);

		$facade = new OltFacade($this->model, $this->olt);

		// ================== Z T E ==================
		if ($facade->type === 'zte') {
			try {
				$facade->disableCatv($this->model);
			} catch (\Throwable $e) {
				abort(422, "Could not disable CATV on ZTE: " . $e->getMessage());
			}

			$this->model->fill(['catvstatus' => 2])->saveRelations();
			return true;
		}

		// ================== H U A W E I ==================
		$host = $this->host . ":" . $this->snmpport;

		$onuindex       = $this->model->onuindex;
		$interfaceindex = $this->model->interfaceindex;

		if (!isset($onuindex) || empty($interfaceindex)) {
			[$interfaceindex, $onuindex] = $this->getOnuIndexes();
		}

		try {
			snmp2_set(
				$host,
				$this->writeCommunity,
				"1.3.6.1.4.1.2011.6.128.1.1.2.63.1.2.$interfaceindex.$onuindex.1",
				"i",
				2
			);
		} catch (\Throwable $e) {
			abort(422, "Could not disable CATV on Huawei!");
		}

		$this->model->fill(['catvstatus' => 2])->saveRelations();
		return true;
	}


    protected function provision()
    {
        $resync = (bool)($this->data['resync'] ?? false);

        if(alreadyTriggered($this->model->sn, 20)) return true;

        if ($resync) {

            $sn = $this->model->sn;
            $rawsn = $this->model->rawsn;
            $interfaceindex = $this->model->interfaceindex;
            $interfacename = $this->model->interfacename;
            $interfacealias = $this->model->interfacealias;
            $board = $this->model->board;
            $port = $this->model->port;
            $onuindex = $this->model->onuindex;
            $type = $deposit->content[0]['snapshot']['model'] ?? null;
            $softwareversion = $this->model->softwareversion;
            $hwmodel = $this->model->hwmodel;

            $this->olt = $this->model->getLoadedRelation('olt', true);
            abort_if(empty($this->olt), 422, "Could not find the OLT of device!");
            $this->setupCredentials($this->olt);

        } else {

            $data = \App\Repositories\Action::dispatchNow("readunconfiguredonu", ["model" => null]);

            foreach ($data['result'] as $key => $value) {
                if($value['sn'] == $this->model->sn || $value['rawsn'] == $this->model->rawsn) {
                    $sn = $value['sn'];
                    $rawsn = $value['rawsn'];
                    $interfaceindex = $value['interfaceindex'];
                    $interfacename = $value['interfacename'];
                    $interfacealias = $value['interfacealias'];
                    $shelf_no = $value['shelf_no'];
                    $board = $value['board'];
                    $port = $value['port'];
                    $type = $value['type'];
                    $softwareversion = $value['softwareversion'];
                    $hwmodel = $value['hwmodel'];

                    $this->olt = getRelationship($value['olt']);
                    abort_if(empty($this->olt), 422, "Could not find the OLT of device!");
                    $this->setupCredentials($this->olt);
                    $host = $this->host.":".$this->snmpport;

                    // To check if this ONU is already provisioned to the same interfaceindex or is this any other onu. If any other onu do not unprovision
                    $hex_sn = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.". $this->model->interfaceindex . ".".$this->model->onuindex, $this->timeout, $this->retry);
                    $snmp_sn = normalizeSnmp($hex_sn);
                    $snmp_rawsn = snToRawSN($snmp_sn);

                    if(isset($this->model->onuindex) && $rawsn==$snmp_rawsn) {
                        try {
                       //     $this->unprovision();
                        } catch (\Throwable $e) {}
                    }

                    // Erblin - this needs to be added in case if unprovision will fail  in the try / catch section.
                    // There are cases when the onu is still provisioned to any other port and it needs to be deleted before
                    // provisioning it again. so it will check if onu exist. if yes, remove serviceport, remove onu and then provsion.
                    elseif(isset($this->model->onuindex) && $rawsn!=$snmp_rawsn)
                    {
                        $data = \App\Repositories\Action::dispatchNow('ManageOlt', ['model' => $this->olt->id, 'action' => 'checkExistOnu']);
                        $this->model = $this->model->fresh();
                        foreach (($data['result'] ?? []) as $key => $value2) {

                            if(strtoupper($value2['sn']) == strtoupper($this->model->sn) || strtoupper($value2['rawsn']) == strtoupper($this->model->rawsn))
                            {
                                try {
                             //       $this->unprovision();
                                } catch (\Throwable $e) {}
                                $interfaceindex = $value2['interfaceindex'];
                            }
                    }
                  }

                    $this->model->fill([
                        "sn" => $sn,
                        "rawsn" => $rawsn,
                        "interfaceindex" => $interfaceindex,
                        "interfacename" => $interfacename,
                        "interfacealias" => $interfacealias,
                        "shelf_no" => $shelf_no,
                        "board" => $board,
                        "port" => $port,
                        "softwareversion" => $softwareversion,
                        "hwmodel" => $hwmodel,
                        "olt" => $value['olt'],
                        "onu" => "OLT - {$this->olt->model} {$value['interfacename']}",
                        "type" => $type
                    ])->saveRelations();

                    break;
                }
            }
        }

        abort_if(!isset($board) || !isset($port) || $board === "" || $port === "", 422, "Could not fetch board/port number of this product from OLT!");

        if(alreadyTriggered($this->olt->id."-".$board."-".$port, 2)) {
            sleep(2);
        }

        $response = (new OltFacade($this->model, $this->olt))
            ->provision($this->olt, $this->model, $this->data);

        if ($response) $this->model->fill($response);

        $this->model->fill([
            'olt' => [
                'from' => 'backbone/olts',
                'value' => $this->olt->id,
                'name' => $this->olt->name
            ]
        ])
        ->setRawRelation('backbone.olts', $this->olt->id)
        ->saveQuietly();

        try {
            $this->syncCatv();
        } catch (\Throwable $e) {}

        $data = \App\Repositories\Action::dispatch('ManageOlt', [
            'model' => $this->olt->id,
            'data' => ['interfaceindex' => $this->model->interfaceindex, 'onuindex' => $this->model->onuindex],
            'action' => 'importOnu'
        ])->delay(2);

        return true;
    }

    /**
     * @param  \App\AppModel $deposit
     * @param  string|null $type
     *
     * @return \App\AppModel
     */
    public function findProduct($deposit, $type)
    {
        if (! empty($type) && is_string($type)) {
            try {

                $product = model('warehouse/products')
                    ->where('created_at', '!=', null)
                    ->where('tags', 'ONU')
                    ->where('model', $type)
                    ->caseInsensitive()
                    ->first();

                if ($product) return $product;

            } catch (\Throwable $th) {
                report($th);
            }
        }

        $productId = $deposit->content[0]['snapshot']['product']['value'] ?? null;
        if(empty($productId)) {
            $productId = $deposit->content[0]['snapshot']['id'] ?? null;
        }

        $product = model('warehouse/products')->find($productId);
        abort_if(empty($product), 422, 'Product not found!');
        return $product;
    }

	public function createServicePort()
	{
		// Keep model fresh
		$this->model = $this->model->fresh();

		// Decide vendor
		$facade = new OltFacade($this->model, $this->olt);

		// ================== Z T E  ==================
	if ($facade->type === 'zte') {
		// Resolve PON name
		$shelf = $this->model->shelf_no ?? $this->model->frame ?? null;
		$board = $this->model->board ?? null;
		$port  = $this->model->port  ?? null;

		$ponName = null;
		if (is_numeric($shelf) && is_numeric($board) && is_numeric($port)) {
			$shelf   = ((int)$shelf === 0) ? 1 : (int)$shelf; // normalize 0→1 if needed
			$ponName = "gpon_{$shelf}/{$board}/{$port}";
		} else {
			$ponName = $this->resolveZtePonNameFromModel($this->model) ?? null;
		}

		$vlan    = (int)($this->data['vlan'] ?? $this->model->vlan ?? 0);
		$gemport = (int)($this->data['gemport'] ?? 1);

		$ontId = (int)($this->model->onuindex ?? $this->model->onu_id ?? $this->model->ont_id ?? 0);
		if ($ontId <= 0) {
			foreach ([
				$this->model->onu_name ?? null,
				$this->model->name ?? null,
				$this->model->iface_name ?? null,
				$this->model->gpon_onu ?? null,
				$this->model->interface ?? null,
				$this->model->description ?? null,
			] as $s) {
				if (is_string($s) && preg_match('~:(\d+)\s*$~', $s, $m)) { $ontId = (int)$m[1]; break; }
			}
		}

		abort_if(empty($ponName) || !preg_match('~^gpon_\d+/\d+/\d+$~', $ponName), 422, 'Cannot resolve PON name (expected like gpon_1/8/16).');
		abort_if($vlan <= 0, 422, 'Invalid VLAN.');
		abort_if($ontId <= 0, 422, 'Invalid ONT ID.');

		// Call ZTE via expect (credentials from OLT model)
		$flowHints = [
			'flow_vlan'     => $vlan,
			'flow_index'    => $vlan,
			'flow_priority' => 2,
			'gemport'       => max(1, $gemport),
			'iphost'        => 2,
			'vport'         => 2,
			'service_role'  => 'data',
			'veip'          => 1,
			'switch_port'   => 'switch_0/1',
		];

		$res = $facade->createServicePortViaTelnet(
			$ponName,
			$ontId,
			$vlan,
			null,                                // preferred SP (let script pick max+1)
			1,                                   // vport ignored
			$this->olt->telnet_username,
			$this->olt->telnet_password,
			$this->olt->olt_ip,
			(int)$this->olt->telnet_port,
			$flowHints
		);

		// Persist + return (keep your gemport metadata if you use it elsewhere)
		$service_ports = (array)($this->model->service_ports ?? []);
		$service_ports[] = [
			'vlan'         => $vlan,
			'service_port' => $res['service_port'],
			'service_type' => 'data',
			'gemport'      => $gemport,
			'sp_status'    => $res['sp_status'] ?? null,
			'flow_status'  => $res['flow_status'] ?? null,
		];
		$this->model->fill(['service_ports' => $service_ports])->saveQuietly();

		$this->response = [
			'vlan'         => $vlan,
			'service_port' => $res['service_port'],
			'service_type' => 'data',
			'gemport'      => $gemport,
			'sp_status'    => $res['sp_status'] ?? 'unknown',
			'flow_status'  => $res['flow_status'] ?? 'unknown',
		];
		return $this->response;
	}


		// ================= H U A W E I  (unchanged) =================
		$host = $this->host . ":" . $this->snmpport;

		$onuindex       = $this->model->onuindex;
		$interfaceindex = $this->model->interfaceindex;

		if (!isset($onuindex) || empty($interfaceindex)) {
			[$interfaceindex, $onuindex] = $this->getOnuIndexes();
		}

		$vlan = (int)($this->data['vlan'] ?? 0);
		abort_if(empty($vlan), 422, 'vlan cannot be a valid int and cannot be empty.');
		$gemport = (int)($this->data['gemport'] ?? 1);

		[$dlSelected, $ulSelected] = $this->getSelectedTraficTable($facade, null, $vlan);

		@ $facade->activateOnt($interfaceindex, $onuindex);

		$service_ports = (array) $this->model->service_ports;

		$service_port = $facade->createServicePort(
			$interfaceindex,
			$onuindex,
			$vlan,
			$dlSelected['index'],
			$ulSelected['index'],
			$gemport
		);

		$service_type = 'data';
		$vlans = $this->olt->configurations['vlan'] ?? [];
		foreach ($vlans as $vValue) {
			if (($vValue['index'] ?? null) == $vlan) {
				if (($vValue['used_for_iptv'] ?? false) == true) $type = 'iptv';
				if (($vValue['used_for_voip'] ?? false) == true) $type = 'voip';
				if (($vValue['used_for_mgmt'] ?? false) == true) $type = 'mng';
				if (($vValue['used_for_data'] ?? false) == true) $type = 'data';
				break;
			}
		}

		$service_ports[] = [
			'vlan' => $vlan,
			'service_port' => $service_port,
			'service_type' => $service_type,
			'service_port_download' => $dlSelected['name'],
			'service_port_upload' => $ulSelected['name']
		];

		$this->model->fill(['service_ports' => $service_ports])->saveQuietly();

		$this->response = [
			'vlan' => $vlan,
			'service_port' => $service_port,
			'service_type' => $service_type,
			'service_port_download' => $dlSelected['name'],
			'service_port_upload' => $ulSelected['name']
		];
		return $this->response;
	}

	private function resolveZtePonNameFromModel($m): ?string
	{
		// 1) Explicit "pon" field or payload
		if (!empty($m->pon) && is_string($m->pon)) {
			$p = trim($m->pon);
			// normalize gpon-olt_ → gpon_
			$p = preg_replace('~^gpon-olt_~i', 'gpon_', $p);
			if (preg_match('~^gpon_\d+/\d+/\d+$~', $p)) {
				return $p;
			}
			// Also accept bare "1/8/16" in pon
			if (preg_match('~^(\d+/\d+/\d+)$~', $p, $mm)) {
				return "gpon_" . $mm[1];
			}
		}

		// Helper: strip to gpon_1/8/16 from any string
		$stripToPon = function (?string $s): ?string {
			if (!is_string($s) || $s === '') return null;
			// match "gpon-(olt|onu)_1/8/16"
			if (preg_match('~gpon-(?:olt|onu)_(\d+/\d+/\d+)~i', $s, $mm)) {
				return "gpon_" . $mm[1];
			}
			// match "gpon_1/8/16"
			if (preg_match('~\bgpon_(\d+/\d+/\d+)\b~i', $s, $mm)) {
				return "gpon_" . $mm[1];
			}
			// match "... 1/8/16 ..." when obviously GPON
			if (preg_match('~\b(\d+/\d+/\d+)\b~', $s, $mm) && stripos($s, 'gpon') !== false) {
				return "gpon_" . $mm[1];
			}
			return null;
		};

		// 2/3/5) Try common string fields that often contain the interface
		foreach ([
			$m->iface_name  ?? null,
			$m->gpon_onu    ?? null,
			$m->interface   ?? null,
			$m->onu_name    ?? null,
			$m->name        ?? null,
			$m->description ?? null,
		] as $cand) {
			$got = $stripToPon($cand);
			if ($got) return $got;
		}

		// 4) Try numeric F/S/P style fields present on many models
		$frame = null; $slot = null; $port = null;
		// common aliases
		foreach (['frame','shelf_no'] as $k) {
			if (isset($m->$k) && is_numeric($m->$k)) { $frame = (int)$m->$k; break; }
		}
		foreach (['slot','board'] as $k) {
			if (isset($m->$k) && is_numeric($m->$k)) { $slot = (int)$m->$k; break; }
		}
		foreach (['port','gpport','pon_port'] as $k) {
			if (isset($m->$k) && is_numeric($m->$k)) { $port = (int)$m->$k; break; }
		}
		if ($frame !== null && $slot !== null && $port !== null
			&& $frame >= 0 && $slot >= 0 && $port >= 0) {
			return "gpon_{$frame}/{$slot}/{$port}";
		}

		// Nothing worked
		return null;
	}

    public function modifyServicePort()
    {
        $this->model = $this->model->fresh();
        logTelnet("createServicePort", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }
        $id = (int)($this->data['servicePort'] ?? 0);
        abort_if(empty($id), 422, 'servicePort cannot be a valid int and cannot be empty.');
        $vlan = (int)($this->data['vlan'] ?? 0);
        abort_if(empty($vlan), 422, 'vlan cannot be a valid int and cannot be empty.');
        $gemport = (int)($this->data['gemport'] ?? 1);

        $huawei = new OltFacade($this->model, $this->olt);

        $ipTrafficTable = $this->olt['configurations']['ipTrafficTable'] ?? [];

        [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($huawei, null, $vlan);

        $service_ports = (array) $this->model->service_ports;

        $huawei->removeServicePort($id);
        foreach ($service_ports as $key => $service_port) {
            if ($service_port['service_port'] == $id) {
                unset($service_ports[$key]);
            }
        }

        $service_type = 'data';
        $vlans = $this->olt->configurations['vlan'] ?? [];
        foreach ($vlans as $vValue) {
            if($vValue['index'] == $vlan) {
                if (($vValue['used_for_iptv'] ?? false) == true) $type = 'iptv';
                if (($vValue['used_for_voip'] ?? false) == true) $type = 'voip';
                if (($vValue['used_for_mng'] ?? false) == true) $type = 'mng';
                if (($vValue['used_for_data'] ?? false) == true) $type = 'data';
                break;
            }
        }
        @$huawei->activateOnt($interfaceindex, $onuindex);
        $service_ports = array_values($service_ports);
        $service_port = $huawei->createServicePort(
            $interfaceindex,
            $onuindex,
            $service_type,
            $dlSelected['index'],
            $ulSelected['index'],
            $gemport
        );
        $service_ports[] = [
            'vlan' => $vlan,
            'service_port' => $service_port,
            'service_type' => $service_type,
            'service_port_download' => $dlSelected['name'],
            'service_port_upload' => $ulSelected['name']
        ];

        $this->model->fill(['service_ports' => $service_ports])->saveQuietly();

        $this->response = [
            'vlan' => $vlan,
            'service_port' => $service_port,
            'service_type' => 'data',
            'service_port_download' => $dlSelected['name'],
            'service_port_upload' => $ulSelected['name']
        ];
    }

    public function removeServicePort()
    {
        // Always refresh the model
        $this->model = $this->model->fresh();
        logTelnet("removeServicePort", null, $this->olt, $this->model);

        // Initialize OLT facade (routes per vendor)
        $facade = new OltFacade($this->model, $this->olt);

        // =============================== Z T E ===================================
		if ($facade->type === 'zte') {
			logTelnet("removeServicePort (ZTE)", null, $this->olt, $this->model);

			// --- Get VLAN or ServicePort from request payload ---
			$targetVlan = (int)($this->data['vlan'] ?? 0);
			$targetSp   = (int)($this->data['id'] ?? 0);

			// --- Build filtered service_ports list ---
			$filteredPorts = [];
			foreach ((array)$this->model->service_ports as $sp) {
				$spVlan = (int)($sp['vlan'] ?? 0);
				$spId   = (int)($sp['service_port'] ?? 0);
				if ($spVlan === $targetVlan || $spId === $targetSp) {
					$filteredPorts[] = $sp;
					break; // only one port — stop here
				}
			}

			// --- No match in DB → abort safely ---
			abort_if(empty($filteredPorts), 422, "Couldn't find the selected service port (VLAN $targetVlan / ID $targetSp) in DB.");

			// --- Clone model for ZTE facade with only the selected service_port ---
			$onu = clone $this->model;
			$onu->service_ports = $filteredPorts;

			// --- Call ZTE remove (only this one VLAN) ---
			$removed = $facade->removeServicePort($onu);

			// --- DB cleanup ---
			$service_ports = (array)($this->model->service_ports ?? []);
			foreach ($service_ports as $key => $sp) {
				$spVlan = (int)($sp['vlan'] ?? 0);
				$spId   = (int)($sp['service_port'] ?? 0);
				if ($spVlan === $targetVlan || $spId === $targetSp) {
					unset($service_ports[$key]);
				}
			}

			$this->model->fill(['service_ports' => array_values($service_ports)])->saveQuietly();

			logger()->info('ZTE removeServicePort DB cleanup', [
				'removed_vlan' => $targetVlan,
				'removed_service_port' => $targetSp,
				'olt' => $this->olt->name ?? 'N/A',
				'model_id' => $this->model->id ?? null,
			]);

			$this->response = [
				'removed' => count($removed),
				'entries' => $removed,
			];
			return;
		}


        // ======================== H U A W E I ==============================

        $host = $this->host . ":" . $this->snmpport;
        $id = (int)($this->data['id'] ?? 0);

        $huawei = new OltFacade($this->model, $this->olt);
        $huawei->removeServicePort($id);

        // --- Clean up DB
        $service_ports = (array)$this->model->service_ports;
        foreach ($service_ports as $key => $service_port) {
            if ($service_port['service_port'] == $id) {
                unset($service_ports[$key]);
            }
        }

        $this->model->fill(['service_ports' => array_values($service_ports)])->saveQuietly();

        $this->response = [
            'removed' => 1,
            'id' => $id,
        ];
    }

    public function displayWanInfo()
    {
        $data = [];

        $onuindex = $this->model->onuindex;
        $board = $this->model->board;
        $port = $this->model->port;

        $telnetPort = $this->olt->telnet_port ? $this->olt->telnet_port : 23;
        [$servicePort1, $servicePort2] = collect($this->model->service_ports ?? [])->pluck('service_port')->pad(2, 2500)->all();
        $file = storage_path('Telnet/displayWanInfo.sh');
        exec("$file {$this->olt->olt_ip} $telnetPort {$this->olt->telnet_username} \"{$this->olt->telnet_password}\" 0 $board $port $onuindex", $data);

        return implode("\r\n", (array) $data);
    }

    public function addWanConnection()
    {
        $this->model = $this->model->fresh();
        logTelnet("addWanConnection", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }
        $vlan = (int)($this->data['vlan'] ?? 0);
        abort_if(empty($vlan), 422, 'vlan cannot be a valid int and cannot be empty.');

        $wanIndex = (int)($this->data['wanIndex'] ?? 0);
        $configMode = (int)($this->data['configMode'] ?? 1);
        $priority = (int)($this->data['priority'] ?? 0);

        $huawei = new OltFacade($this->model, $this->olt);

        $huawei->addWanConnection(
            $this->model->interfaceindex,
            $onuindex,
            $vlan,
            $wanIndex,
            $configMode,
            $priority
        );
    }

    public function addInternetConfig()
    {
        $this->model = $this->model->fresh();
        logTelnet("addInternetConfig", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }
        $vlan = (int)($this->data['vlan'] ?? 0);
        abort_if(empty($vlan), 422, 'vlan cannot be a valid int and cannot be empty.');

        $wanIndex = (int)($this->data['wanIndex'] ?? 1);
        $configMode = (int)($this->data['configMode'] ?? 1);
        $priority = (int)($this->data['priority'] ?? 0);

        $huawei = new OltFacade($this->model, $this->olt);

        $huawei->addWanConnection(
            $this->model->interfaceindex,
            $onuindex,
            $vlan,
            $wanIndex,
            $configMode,
            $priority
        );

        @$huawei->configurePolicyRouteProfile($this->model->interfaceindex,$onuindex, "albismart");
        @$huawei->configureOntInternetConfig($this->model->interfaceindex,$onuindex, 1);
        @$huawei->configureWanConfig($this->model->interfaceindex,$onuindex, "albismart");

    }

    public function deactivateOnt()
    {
        $this->model = $this->model->fresh();
        logTelnet("deactivateOnt", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }

        $huawei = new OltFacade($this->model, $this->olt);

        $huawei->deactivateOnt(
            $this->model->interfaceindex,
            $onuindex,
        );
    }

    public function activateOnt()
    {
        $this->model = $this->model->fresh();
        logTelnet("activateOnt", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }

        $huawei = new OltFacade($this->model, $this->olt);

        $huawei->activateOnt(
            $this->model->interfaceindex,
            $onuindex,
        );
    }

    public function configurePolicyRouteProfile()
    {
        $this->model = $this->model->fresh();
        logTelnet("configurePolicyRouteProfile", null, $this->olt, $this->model);

        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }

        $policyRouteConfigProfile = $this->data['policyRouteConfigProfile'];

        $huawei = new OltFacade($this->model, $this->olt);

        $huawei->configurePolicyRouteProfile(
            $this->model->interfaceindex,
            $onuindex, $policyRouteConfigProfile
        );
    }

    /**
     * @param  \App\AppModel  $service
     * @return boolean
     */
    protected function hasCatv($service)
    {
        return ($service->integrations['televisions']['catv']['enable'] ?? false) == true;
    }

    public function syncCatv()
    {
        $sub = $this->model->getLoadedRelation("subscription", true);
        abort_if(empty($sub), 422, "Subscription not found!");

        $service = model("crm/services")->find($sub->content[0]['snapshot']['id'] ?? null);
        abort_if(empty($service), 422, "Service not found!");

        $nextDate = getNextInvoiceDateWithGrace($sub);

        if ($nextDate && $nextDate > now()) {
            updateInternetDeactivation($this->model->sn, $sub, $nextDate, "internet/onu");
        }

        try {
            if ($nextDate && $nextDate > now()) {
                $this->activateOnt();
            } else {
                if (requestFor()->id == '657a10e9e7cf4a37b65e21ad') {
                    $this->deactivateOnt();
                }

            }
        } catch (\Throwable $th) {}

        $iptv_service = $this->model->service_port_configs['catv_service'] ?? null;
        if (is_bool($iptv_service)) {
            try {
                if ($iptv_service) {
                    $this->enableCatv();
                } else {
                    $this->disableCatv();
                }
            } catch (\Throwable $th) {}

            return;
        }

        if ((requestFor()->getSettings('5c7d2e1bfdce270ad431e703')['catv']['enable'] ?? false) === false) {
            return;
        }

        if ($nextDate && $nextDate > now() && $this->hasCatv($service)) {
            $this->enableCatv();
        } else {
            $this->disableCatv();
        }
    }

    public function configureTr069()
    {
        $this->model = $this->model->fresh();
        $olt = $this->olt ?: $this->model->getLoadedRelation('olt', true);
        abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");

        $interfaceindex = (int)($this->model->interfaceindex ?? $this->data['interfaceindex'] ?? 0);
        $onuindex       = (int)($this->model->onuindex ?? $this->data['onuindex'] ?? 0);
        abort_if($interfaceindex <= 0 || $onuindex <= 0, 422, "Invalid ONU indexes for TR-069 configuration.");

        $profileName = $this->data['profileName'] ?? ($olt->configurations['tr069OltProfiles'][0]['profileNameTr069'] ?? null);
        abort_if(empty($profileName), 422, "TR-069 profile name missing.");

        $profileData    = $this->data['profileData'] ?? null;
        $managementVlan = $this->data['managementVlan'] ?? null;

        info('ManageOnu::configureTr069 dispatch received', [
            'onu_id'        => $this->model->id ?? null,
            'sn'            => $this->model->sn ?? null,
            'ifIndex'       => $interfaceindex,
            'ontId'         => $onuindex,
            'profile'       => $profileName,
            'hasProfileData'=> is_array($profileData),
            'managementVlan'=> $managementVlan,
        ]);

        $facade = new OltFacade($this->model, $olt);
        $facade->configureTr069Server($interfaceindex, $onuindex, $profileName, $profileData, $managementVlan);

        info('ManageOnu::configureTr069 completed', [
            'onu_id'  => $this->model->id ?? null,
            'sn'      => $this->model->sn ?? null,
            'ifIndex' => $interfaceindex,
            'ontId'   => $onuindex,
        ]);

        return true;
    }

	public function changeMode()
	{
		// --- Inputs ---
		$capability = $this->data['capability'] ?? null; // "bridging" | "routing" | "hybrid"
		$vlan = 1;

		// Resolve ethernet ports & VLAN (original logic preserved)
		if (!empty($this->data['ethernetport'])) {
			$ethernets = [[ 'index' => $this->data['ethernetport'] ]];

			if ($capability === "bridging" || $capability === "hybrid") {
				$vlan = $this->data['vlan'] ?? 1;
			}
		} else {
			$ethernets = $this->model->ethernetports ?? [];

			$vlanRow = collect($this->model->service_ports ?? [])->firstWhere('service_type', 'data');
			abort_if(empty($vlanRow), 422, 'Cannot find data type vlan');
			$vlan = $vlanRow['vlan'];
		}

		// --- ZTE fast-path ---
		if (isset($this->olt->vendor) && strtoupper($this->olt->vendor) === 'ZTE') {
			if (empty($ethernets)) {
				return;
			}

			$facade = new OltFacade($this->model, $this->olt);

			// Normalize UNI list
			$ports = array_map(fn ($e) => (int)($e['index'] ?? 0), $ethernets);

			// Optional tagged VLANs for hybrid/trunk
			$tagged = [];
			if (!empty($this->data['tagged']) && is_array($this->data['tagged'])) {
				$tagged = array_values(array_filter(array_map('intval', $this->data['tagged'])));
			}

			$cap = strtolower((string)$capability);

			if ($cap === 'hybrid') {
				// HYBRID/TRUNK: use only configHybridEthPort (do not touch mode 1/5)
				$facade->ConfigHybrid([
					'interfaceindex' => (int)$this->model->interfaceindex,
					'onuindex'       => (int)$this->model->onuindex,
					'ethernetports'  => $ports,
					'vlan'           => (int)$vlan,  // native VLAN
					'tagged'         => $tagged,     // optional tagged VLANs
					'data'           => $this->data ?? [],
				]);

				\App\Repositories\Action::dispatch('ManageOlt', [
					'model'  => $this->olt->id,
					'data'   => [
						'interfaceindex' => $this->model->interfaceindex,
						'onuindex'       => $this->model->onuindex
					],
					'action' => 'importOnu'
				])->delay(2);

				if (empty($this->data['ethernetport'])) {
					$this->model->fill(['configured_as' => 'Bridge'])->saveRelations();
				}
				return;
			}

			// ACCESS/ROUTING path for ZTE (bridging/routing)
			// NOTE: method name is case-sensitive -> use zteChangeMode
			$facade->ChangeMode([
				'capability'     => $capability, // "bridging" | "routing"
				'interfaceindex' => (int)$this->model->interfaceindex,
				'onuindex'       => (int)$this->model->onuindex,
				'vlan'           => (int)$vlan,
				'ethernetports'  => $ports,
				'data'           => $this->data ?? [],
				'config_method'  => $this->model->config_method ?? null,
			]);

			\App\Repositories\Action::dispatch('ManageOlt', [
				'model'  => $this->olt->id,
				'data'   => [
					'interfaceindex' => $this->model->interfaceindex,
					'onuindex'       => $this->model->onuindex
				],
				'action' => 'importOnu'
			])->delay(2);

			return; // Skip Huawei logic below
		}

		// --- TR-069 short-circuit (original logic) ---
		if ($this->model->config_method == 'tr069' && empty($this->data['ethernetport'])) {
			if (empty($this->data['ethernetport'])) {
				$this->model->fill([
					'configured_as' => ($capability == "bridging" || $capability == "hybrid")
						? 'Bridge'
						: 'Router'
				])->saveRelations();
			}
			return;
		}

		// --- If no ethernet ports, nothing to do (original logic) ---
		if (empty($ethernets)) return;

		// --- Huawei path (unchanged) ---
		$capForHw = ($capability === 'hybrid') ? 'bridging' : $capability;
		$huawei = new OltFacade($this->model, $this->olt);

		if ($capForHw == "bridging") {
			foreach ($ethernets as $ethernet) {
				$huawei->createVlanOnEth(
					$this->model->interfaceindex,
					$this->model->onuindex,
					$vlan,
					$ethernet['index']
				);
				if ($vlan != 1) {
					@$huawei->disableRouteOnEth(
						$this->model->interfaceindex,
						$this->model->onuindex,
						$ethernet['index']
					);
				}
			}

			if (empty($this->data['ethernetport'])) {
				$this->model->fill(['configured_as' => 'Bridge'])->saveRelations();
			}
		} elseif ($capForHw == "routing") {
			foreach ($ethernets as $ethernet) {
				@$huawei->createVlanOnEth(
					$this->model->interfaceindex,
					$this->model->onuindex,
					1,
					$ethernet['index']
				);
				@$huawei->enableRouteOnEth(
					$this->model->interfaceindex,
					$this->model->onuindex,
					$ethernet['index']
				);
			}

			if (empty($this->data['ethernetport'])) {
				$this->model->fill(['configured_as' => 'Router'])->saveRelations();
			}
		}

		// --- Import ONU (original Huawei behavior) ---
		\App\Repositories\Action::dispatch('ManageOlt', [
			'model' => $this->olt->id,
			'data'  => [
				'interfaceindex' => $this->model->interfaceindex,
				'onuindex'       => $this->model->onuindex
			],
			'action' => 'importOnu'
		])->delay(2);
	}

    public function configHybridEthPort()
    {
        $rawVlans = $this->data['vlan'] ?? [];
        $ethIndex = $this->data['ethIndex'] ?? null;

        abort_if(!is_numeric($ethIndex), 422, "Invalid ethernet port index");
        $ethIndex = (int)$ethIndex;

        if (!is_array($rawVlans)) {
            $rawVlans = [$rawVlans];
        }

        $sanitizedVlans = [];
        $hasPlaceholders = false;

        foreach ($rawVlans as $value) {
            if (is_numeric($value)) {
                $intVal = (int)$value;
                if ($intVal >= 1 && $intVal <= 4094) {
                    $sanitizedVlans[] = $intVal;
                }
            } else {
                $hasPlaceholders = true;
            }
        }

        $sanitizedVlans = array_values(array_unique($sanitizedVlans));

        $existingPort = collect($this->model->ethernetports ?? [])
            ->first(function ($port) use ($ethIndex) {
                return (int)($port['index'] ?? 0) === $ethIndex;
            });

        $existingVlans = [];
        if (is_array($existingPort)) {
            if (is_numeric($existingPort['vlan_id'] ?? null)) {
                $existingVlans[] = (int)$existingPort['vlan_id'];
            }

            foreach ((array)($existingPort['allowedVlans'] ?? []) as $allowed) {
                if (is_numeric($allowed)) {
                    $existingVlans[] = (int)$allowed;
                }
            }

            $existingVlans = array_values(array_unique(array_filter($existingVlans, function ($v) {
                return $v >= 1 && $v <= 4094;
            })));
        }

        if ($hasPlaceholders && !empty($existingVlans)) {
            $sanitizedVlans = array_merge($existingVlans, $sanitizedVlans);
        } elseif (empty($sanitizedVlans) && !empty($existingVlans)) {
            $sanitizedVlans = $existingVlans;
        }

        $sanitizedVlans = array_values(array_unique($sanitizedVlans));

        abort_if(empty($sanitizedVlans), 422, "At least one valid VLAN must be provided");

        $oltFacade = new OltFacade($this->model, $this->olt);

        $result = $oltFacade->configHybridEthPort(
            $this->model->interfaceindex,
            $this->model->onuindex,
            $sanitizedVlans,
            $ethIndex
        );

        \App\Repositories\Action::dispatch('ManageOlt', [
            'model' => $this->olt->id,
            'data' => [
                'interfaceindex' => $this->model->interfaceindex,
                'onuindex' => $this->model->onuindex
            ],
            'action' => 'importOnu'
        ])->delay(2);

        return $result;
    }


   public function hwSlotTable()
    {
        $huawei = new OltFacade($this->model, $this->olt);
        $result = $huawei->hwSlotTable();

        return $result;
    }


    protected function checkEthernet($port, $board, $freeOnuIndex, $defaultDataVlan)
    {
        $ethernets = $this->model->ethernetports ?? [];
        if(empty($ethernets)) return;

        $telnet = new Telnet($this->olt, $this->model);
        $connection = $telnet->Connect();
        $telnet->DoCommand('enable', $connection);
        $telnet->DoCommand('scroll 512', $connection);
        $telnet->DoCommand('config', $connection);
        $telnet->DoCommand("interface gpon 0/$board", $connection);

        foreach ($ethernets as $ethernet) {
            $mode = strtolower(($ethernet["mode"] ?? null));
            if(empty($mode)) continue;

            if($mode == "lan") {
                $telnet->DoCommand("ont port route $port $freeOnuIndex eth {$ethernet['index']} enable", $connection);
                $telnet->DoCommand("", $connection);
            } else if ($mode == "access") {
                $telnet->DoCommand("ont port native-vlan $port $freeOnuIndex eth {$ethernet['index']} vlan $defaultDataVlan priority 0", $connection);
                $telnet->DoCommand("", $connection);
            } else if ($mode == "hybrid") {
                // $telnet->DoCommand("ont port native-vlan $port $freeOnuIndex eth {$ethernet['index']} vlan $defaultDataVlan priority 0", $connection);
                // $telnet->DoCommand("", $connection);
            } else if ($mode == "trunk") {
                $telnet->DoCommand("ont port vlan $port $freeOnuIndex eth {$ethernet['index']} transtaliton $defaultDataVlan 0 user-vlan $defaultDataVlan 0", $connection);
                $telnet->DoCommand("", $connection);
            } else if ($mode == "transparent") {
                $telnet->DoCommand("ont port route $port $freeOnuIndex eth {$ethernet['index']} unconcern", $connection);
                $telnet->DoCommand("", $connection);
            }
        }

        $telnet->Disconnect();

        return true;
    }

    protected function sendAcsRequest()
    {
        $genie = new GenieAcs;

        $device = $this->model->fresh();

        $response = $genie->setCredentials($device);

        $genie->setTag($device, "ConfigUpdate");

        return $response;
    }

    protected function resync()
    {
        $env = requestFor()->id;
        $id = $this->model->id;

        abort_if(alreadyTriggered("onu-resync-$id", 20), 422, "Resync is recently created!");

        Cache::forget("alreadytriggered-onu-migration-{$this->model->sn}");

        dispatch(function () use ($env, $id) {
            app("requestFor")->setEnv($env);

            try {
            //    \App\Repositories\Action::dispatchNow("manageonu", ["model" => $id, "action" => "unprovision"]);
            } catch (\Throwable $e) {}

            \App\Repositories\Action::dispatch("manageonu", ["model" => $id, "action" => "provision", 'data' => ['resync' => true]]);
        })->delay(2);

        return true;
    }

    protected function modifyOnt()
    {
        $env = requestFor()->id;
        $id = $this->model->id;

        $this->model->fill([
            'ontLineprofileName' => (string)($this->data['ontLineprofileName'] ?? ''),
            'type' => (string)($this->data['type'] ?? $this->model->type)
        ])->saveQuietly();
        dispatch(function () use ($env, $id) {
            app("requestFor")->setEnv($env);

            try {
            //    \App\Repositories\Action::dispatchNow("manageonu", ["model" => $id, "action" => "unprovision"]);
            } catch (\Throwable $e) {}

            \App\Repositories\Action::dispatch("manageonu", ["model" => $id, "action" => "provision", 'data' => ['resync' => true]]);
        })->delay(2);

        return true;
    }

    /**
     * @throws \Exception
     */
    public function modifyOntLineProfile()
    {
        $huawei = new OltFacade($this->model, $this->olt);

        abort_if(empty($this->data['newLineProfile']), 422, 'newLineProfile cannot be empty.');

        $huawei->modifyOntLineProfile(
            $this->model->interfaceindex,
            $this->model->onuindex,
            $this->data['newLineProfile']
        );
        $this->model->fill(['ont_profile' => $this->data['newLineProfile']])->saveQuietly();
        return true;
    }

    /**
     * @throws \Exception
     */
    public function modifyOntServiceName()
    {
        $huawei = new OltFacade($this->model, $this->olt);

        abort_if(empty($this->data['newServiceName']), 422, 'newServiceName cannot be empty.');

        $huawei->modifyOntServiceName(
            $this->model->interfaceindex,
            $this->model->onuindex,
            $this->data['newServiceName']
        );

        $this->model->fill(['type' => $this->data['newServiceName']])->saveQuietly();
        return true;
    }

    /**
     * @throws \Exception
     */
    public function getServiceProfileNames()
    {
        return cache()->remember("olt.getServiceProfileNames.{$this->olt->id}", now()->addHour(), function () {
            $huawei = new OltFacade($this->model, $this->olt);
            return $huawei->getServiceProfileNames();
        });
    }

    /**
     * @throws \Exception
     */
    public function getLineProfileNames()
    {
        return cache()->remember("olt.getLineProfileNames.{$this->olt->id}", now()->addHour(), function () {
            $huawei = new OltFacade($this->model, $this->olt);
            return $huawei->getLineProfileNames();
        });
    }

    protected function readLiveSignal()
    {
        if (IS_SANDBOX) return $this->fakeOnuData('1');
        $data = (new OltFacade($this->model))->readLiveSignal($this->model);

        $this->model->fill($data)->saveRelations();

        return $data;
    }

    protected function readOnuSnmp()
    {
        if (IS_SANDBOX) return $this->fakeOnuData('2');
        return (new OltFacade($this->model))->readOnuSnmp($this->model);
    }

    protected function readAll()
    {
        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        if(!isset($onuindex) || empty($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $shelf_no = ( $interfaceindex & bindec('00000001111110000000000000000000') ) >> 19 ;
        $board = ( $interfaceindex & bindec('00000000000001111110000000000000') ) >> 13 ;
        $port = ( $interfaceindex & bindec('00000000000000000001111100000000') ) >> 8;
        $interfaceName = "GPON " . $shelf_no ."/" . $board ."/" . $port;

        $type = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.4.1.5.$interfaceindex.$onuindex"));
        $type = trim(Str::before($type, "("));

        $status = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.$interfaceindex.$onuindex"));

        if($status == "2") {
            $status = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.$interfaceindex.$onuindex"));
        }

        $rxOntSignal = 0;
        $rxOltSignal = 0;
        if($status == "1") {
            $rxOntSignal = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.$interfaceindex.$onuindex"));
            $rxOltSignal = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.$interfaceindex.$onuindex"));

            $rxOntSignal = (int)$rxOntSignal / 100;
            $rxOltSignal = ((int)$rxOltSignal - 10000) / 100;
        }

        $tv = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.9.$interfaceindex.$onuindex"));

        // try {
        //     $rawVlans = clearSNMPResult(@snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.49.1.8.$interfaceindex.$onuindex"));
        // } catch (\Throwable $e) {}

        // $vlans = [];
        // if(!empty($rawVlans)) {
        //     foreach ($rawVlans ?? [] as $vlanKey => $vlanValue) {
        //         $vlans[$this->arrayLastElement($vlanKey)] = $vlanValue;
        //     }
        // }

        $ethernetPortsCount = clearSNMPResult(@snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.47.1.2.$interfaceindex.$onuindex"));
        $rawEthernetPorts = clearSNMPResult(@snmp2_real_walk($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.62.1.22.$interfaceindex.$onuindex"));
        $ethernetPorts = [];
        if(!empty($rawEthernetPorts)) {
            foreach ($rawEthernetPorts ?? [] as $ethKey => $ethValue) {
                $ethernetPorts[] = [
                    "index" => $this->arrayLastElement($ethKey),
                    "status" => $ethValue
                ];
            }
        }

        $catTV = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.63.1.2.$interfaceindex.$onuindex.1"));
        $catTVPower = clearSNMPResult(@snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.51.1.7.$interfaceindex.$onuindex"));
        $catTVPower = (int)$catTVPower / 100;

        if(!empty($this->model->ethernetports)) {
            foreach ($this->model->ethernetports as $ethValue) {
                foreach ($ethernetPorts as $exEthKey => $exEthValue) {
                    if($exEthValue["index"] == $ethValue["index"]) {
                        $ethernetPorts[$exEthKey] = $ethValue;
                        $ethernetPorts[$exEthKey]["status"] = $exEthValue['status'];
                    }
                }
            }
        }

        $data = [
            // "interfacename" => $interfaceName,
            // "board" => $board,
            // "port" => $port,
            "type" => $type,
            // "onu" => "OLT - {$this->olt->model} $interfaceName",
            "status" => $status,
            "rxoltsignal" => $rxOltSignal,
            "rxontsignal" => $rxOntSignal,
            "tv" => $tv,
            "vlans" => $this->model->vlans ?? [],
            "ethernetportcount" => $ethernetPortsCount,
            "ethernetports" => $ethernetPorts,
            "catvstatus" => (int)$catTV,
            "cattvpower" => $catTVPower,
            "onu" => "OLT - {$this->model->model} $interfaceName",
            "updated_at" => now(),
        ];

        $this->model->fill($data)->saveRelations();

        return $data;
    }

    protected function readRunningConfig()
    {
        return (new OltFacade($this->model, $this->olt))
            ->showRunningConfig($this->model, $this->olt);
    }

	protected function readSWInfo()
	{
		// Determine vendor from ONU or OLT model
		$vendorName = strtolower(
			$this->model->vendor
			?? $this->olt->vendor
			?? $this->olt->model
			?? ''
		);

		// If OLT/ONU vendor is ZTE or not Huawei, route via OltFacade
		if (str_contains($vendorName, 'zte')) {
			return (new OltFacade($this->model, $this->olt))
				->readSWInfo($this->model);
		}

		// Huawei SNMP logic (unchanged)
		$host = $this->host . ":" . $this->snmpport;

		$onuindex = $this->model->onuindex;
		$interfaceindex = $this->model->interfaceindex;

		if (!isset($onuindex) || empty($interfaceindex)) {
			[$interfaceindex, $onuindex] = $this->getOnuIndexes();
		}

		$equipmentid = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.45.1.4.$interfaceindex.$onuindex"));
		$ontversionrunningimg = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.45.1.5.$interfaceindex.$onuindex"));
		$ontversionstandbyimg = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.45.1.6.$interfaceindex.$onuindex"));
		$ontdesc = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.145.1.1.1.4.1.5.$interfaceindex.$onuindex"));
		$ontversion = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.45.1.1.$interfaceindex.$onuindex"));
		$ethportnr = clearSNMPResult(snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.47.1.2.$interfaceindex.$onuindex"));
		$potnr = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.3.$interfaceindex.$onuindex"));
		$cattvnr = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.9.$interfaceindex.$onuindex"));

		return [
			"equipmentid" => $equipmentid,
			"ontversionrunningimg" => $ontversionrunningimg,
			"ontversionstandbyimg" => $ontversionstandbyimg,
			"ontdesc" => $ontdesc,
			"ontversion" => $ontversion,
			"ethportnr" => $ethportnr,
			"potnr" => $potnr,
			"cattvnr" => $cattvnr
		];
	}

    protected function readLiveTraffic()
    {
		// Determine vendor from ONU or OLT model
		$vendorName = strtolower(
			$this->model->vendor
			?? $this->olt->vendor
			?? $this->olt->model
			?? ''
		);

		// If OLT/ONU vendor is ZTE or not Huawei, route via OltFacade
		if (str_contains($vendorName, 'zte')) {
			return (new OltFacade($this->model, $this->olt))
				->readLiveTraffic($this->model);
		}


        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        $down = clearSNMPResult(@snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.4.23.1.4.$interfaceindex.$onuindex"));
        $up = clearSNMPResult(@snmp2_get($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.4.23.1.3.$interfaceindex.$onuindex"));

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
        $uptime = @snmp2_get($host, $this->readCommunity, ".1.3.6.1.2.1.1.3.0");
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        return [
            "download" => $down ?? 0,
            "upload" => $up ?? 0,
            "uptime" => $uptime ?? 0
        ];
    }

    /**
     * @param  int $board
     * @param  int $port
     * @param  int $onuindex
     * @return void
     */
    public function provisionAllVoice($board, $port, $onuindex)
    {
        $telnetPort = $this->olt->telnet_port ? $this->olt->telnet_port : 23;

        foreach (((array) $this->model->voip) as $voip) {
            if (empty($voip['number'])) continue;

            $line = (int) str_replace('pots_0/', '', $voip['port']);
            $username = $voip['number']."@".$voip['profile'];
            $linepassword = $voip['password'];
            $telno = $voip['number'];
            $profilename = 'albismart_voip'; // will change later.
            exec(storage_path('Telnet/addVoidNumber.sh')." {$this->olt->olt_ip} $telnetPort {$this->olt->telnet_username} \"{$this->olt->telnet_password}\" 0 $board $port $onuindex $line \"$username\" \"$linepassword\" \"$telno\" \"$profilename\"");

        }
    }
    public function provisionVoice()
    {
        $service_ports = collect($this->model->service_ports ?? []);
        $voip = collect($this->model->voip ?? [])->firstWhere('port', $this->data['port']);
        abort_if(empty($voip['number']), 422, 'Number is not set for the given port.');

        $defaultVoipVlan = collect($this->olt->configurations['vlan'] ?? [])->firstWhere('default_for_voip', true)['index'] ?? null;
        if (! $service_ports->firstWhere('vlan', $defaultVoipVlan)) {
            $huawei = new OltFacade($this->model, $this->olt);
            [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($huawei);

            $service_ports[] = $this->createServicePortForVlan(
                $huawei, 'voip',
                $this->model->interfaceindex, $this->model->onuindex, $defaultVoipVlan,
                $dlSelected, $ulSelected
            );
            $huawei->addWanConnection($this->model->interfaceindex, $this->model->onuindex, $defaultVoipVlan,2,1,0);
            $this->model->fill([
                'service_ports' => $service_ports->values()->all(),
                'service_port_configs.voip_service' => true,
            ])->saveQuietly();
        }

        $telnetPort = $this->olt->telnet_port ? $this->olt->telnet_port : 23;

        $board = $this->model->board;
        $port = $this->model->port;
        $onuindex = $this->model->onuindex;
        $line = (int) str_replace('pots_0/', '', $voip['port']);
        $username = $voip['number']."@".$voip['profile'];
        $linepassword = $voip['password'];
        $telno = $voip['number'];
        $profilename = 'albismart_voip'; // will change later.
        @exec(storage_path('Telnet/addVoidNumber.sh')." {$this->olt->olt_ip} $telnetPort {$this->olt->telnet_username} \"{$this->olt->telnet_password}\" 0 $board $port $onuindex $line \"$username\" \"$linepassword\" \"$telno\" \"$profilename\"");

        return true;
    }

    public function unprovisionVoice()
    {
        $voip = null;
        $voips = $this->model->voip ?? [];
        foreach ($voips as $key => $v) {
            if ($v['port'] == $this->data['port']) {
                $voip = $v;
                $voips[$key] = [
                    "port" => $this->data['port'],
                    "number" => null,
                    "password" => null,
                    "status" => null,
                    "profile" => 'ims.ipko.com',
                ];
            }
        }
        $this->model->fill(['voip' => $voips])->saveQuietly();
        // abort_if(empty($voip['number']), 422, 'Number is not set for the given port.');

        $telnetPort = $this->olt->telnet_port ? $this->olt->telnet_port : 23;

        $board = $this->model->board;
        $port = $this->model->port;
        $onuindex = $this->model->onuindex;
        $line = (int) str_replace('pots_0/', '', $voip['port']);
        @exec(storage_path('Telnet/removeVoidNumber.sh')." {$this->olt->olt_ip} $telnetPort {$this->olt->telnet_username} \"{$this->olt->telnet_password}\" 0 $board $port $onuindex $line");

        return true;
    }

    protected function updateService()
    {
        $huawei = new OltFacade($this->model, $this->olt);

        $service_ports = $this->model->service_ports ?? [];

        [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($huawei);

        foreach ($service_ports ?: [] as $key => $item) {
            [$dl, $ul] = $this->updateServicePortForVlan($huawei, $item['service_port'], $item['vlan'], $dlSelected, $ulSelected);
            // $huawei->updateServicePort($item['service_port'], $dlSelected['index'], $ulSelected['index']);
            $service_ports[$key]['service_port_download'] = $dl['name'];
            $service_ports[$key]['service_port_upload'] = $ul['name'];

        }
        @$huawei->activateOnt($this->model->interfaceindex, $this->model->onuindex);
        $this->model->fill(['service_ports' => $service_ports])->saveQuietly();

        return true;
    }

    protected function syncServicePort()
    {
        $huawei = new OltFacade($this->model, $this->olt);
        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;

        $customer = $this->model->getLoadedRelation("customer", true);
        abort_if(empty($customer), 422, "Customer not found!");

        $type = $customer->getCollectionName() == 'crm/residentials' ? 'residentials' : 'businesses';

        $vlans = collect($this->olt->configurations['vlan'] ?? []);

        $type = $customer->getCollectionName() == 'crm/residentials' ? 'residentials' : 'businesses';
        $defaultDataVlan = $vlans->where('default_vlan', true)->whereIn('data_customer_type', [$type, 'all', null])->first()['index'] ?? null;
        abort_if(empty($defaultDataVlan), 422, "There is no default Data Vlan configured in this OLT!");

        $defaultVoipVlan = $vlans->firstWhere('default_for_voip', true)['index'] ?? null;

        $defaultMngVlan = $vlans->firstWhere('default_for_mgmt', true)['index'] ?? null;
        abort_if(empty($defaultMngVlan), 422, "There is no default MNG Vlan configured in this OLT!");

        $defaultIPTV = $vlans->firstWhere('default_for_iptv', true)['index'] ?? null;

        [$dlSelected, $ulSelected] = $this->getSelectedTraficTable($huawei);

        $service_ports = collect($this->model->service_ports ?? []);

        @$huawei->activateOnt($interfaceindex, $onuindex);
        if (($this->model->service_port_configs['data_service'] ?? true)) {
            if (! $service_ports->firstWhere('vlan', $defaultDataVlan)) {
                $service_ports[] = $this->createServicePortForVlan($huawei, 'data', $interfaceindex, $onuindex, $defaultDataVlan, $dlSelected, $ulSelected);
            }
        } else {
            if ($servicePort = $service_ports->firstWhere('vlan', $defaultDataVlan)) {
                $huawei->removeServicePort($servicePort['service_port']);
                foreach ($service_ports as $key => $service_port) {
                    if ($service_port['vlan'] == $defaultDataVlan) unset($service_ports[$key]);
                }
            }
        }

        if ($defaultVoipVlan) {
            if (($this->model->service_port_configs['voip_service'] ?? true)) {
                if (! $service_ports->firstWhere('vlan', $defaultVoipVlan)) {
                    $service_ports[] = $this->createServicePortForVlan($huawei, 'voip', $interfaceindex, $onuindex, $defaultVoipVlan, $dlSelected, $ulSelected);
                }
            } else {
                if ($servicePort = $service_ports->firstWhere('vlan', $defaultVoipVlan)) {
                    $huawei->removeServicePort($servicePort['service_port']);
                    foreach ($service_ports as $key => $service_port) {
                        if ($service_port['vlan'] == $defaultVoipVlan) unset($service_ports[$key]);
                    }
                }
            }
        }



        if (! $service_ports->firstWhere('vlan', $defaultMngVlan)) {
            $service_ports[] = $this->createServicePortForVlan($huawei, 'mng', $interfaceindex, $onuindex, $defaultMngVlan, $dlSelected, $ulSelected);
        }

        if ($defaultIPTV) {
            if (($this->model->service_port_configs['iptv_service'] ?? true)) {
                if (! $service_ports->firstWhere('vlan', $defaultIPTV)) {
                    $service_port = $this->createServicePortForVlan($huawei, 'iptv', $interfaceindex, $onuindex, $defaultIPTV, $dlSelected, $ulSelected);
                    $service_ports[] = $service_port;

                    @$huawei->createVlanOnEth($interfaceindex, $onuindex, $defaultIPTV, 3);
                    @$huawei->createVlanOnEth($interfaceindex, $onuindex, $defaultIPTV, 4);

                    @$huawei->createBtvIgmpUser($service_port['service_port']);
                    @$huawei->createMulticastVlanMember($service_port['service_port']);
                }
            } else {
                if ($servicePort = $service_ports->firstWhere('vlan', $defaultIPTV)) {
                    @$huawei->removeMulticastVlanMember($servicePort['service_port']);
                    @$huawei->removeBtvIgmpUser($servicePort['service_port']);
                    $huawei->removeServicePort($servicePort['service_port']);
                    foreach ($service_ports as $key => $service_port) {
                        if ($service_port['vlan'] == $defaultIPTV) unset($service_ports[$key]);
                    }
                }
            }
        }


        $this->model->fill(['service_ports' => $service_ports->values()->all()])->saveQuietly();

        try {
            $this->syncCatv();
        } catch (\Throwable $th) {}

        return true;
    }

    protected function updateVlan()
    {
        abort_if(!isset($this->data['vlan']) || !isset($this->data['service_id']), 422, "Data payload is not properly set!");

        $vlan = $this->data['vlan'];
        $service_id = $this->data['service_id'];

        $board = $this->model->board;
        $port = $this->model->port;
        $onuindex = $this->model->onuindex;

        abort_if(!isset($board) || !isset($port) || !isset($onuindex), 422, "Couldn't fetch required parameters from ONU for unprovision!");

        $telnet = new Telnet($this->olt, $this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("undo service-port $service_id", $connection);
        $telnet->DoCommand("", $connection);
        $telnet->DoCommand("", $connection);

        $telnet->DoCommand("service-port $service_id vlan $vlan gpon 0/$board/$port ont $onuindex gemport 1 multi-service user-vlan $vlan tag-transform translate inbound traffic-table index {$this->model->downloadindex} outbound traffic-table index {$this->model->uploadindex}", $connection);
        sleep(1);
        $telnet->DoCommand("", $connection);
        $telnet->DoCommand("", $connection);

        $telnet->Disconnect();

        $this->model->fresh()->fill([
            "vlans" => [$vlan],
            "provisionConfig.defaultDataVlan" => $vlan,
            "provisionConfig.serviceProfileIndex" => $service_id
        ])->saveRelations();

        $this->dispatch("manageonu", ["model" => $this->model->id, "action" => "readAll"])->delay(3);
    }

	public function updateVlanAndEth()
	{
		// Fresh model & indices
		$this->model = $this->model->fresh();

		$onuindex       = $this->model->onuindex ?? null;
		$interfaceindex = $this->model->interfaceindex ?? null;
		if (empty($interfaceindex) || empty($onuindex)) {
			try {
				[$interfaceindex, $onuindex] = $this->getOnuIndexes($this->model);
			} catch (\Throwable $e) {
				abort(422, "Couldn't determine ONU index and interface index!");
			}
		}

		$facade = new OltFacade($this->model, $this->olt);

		// ===================== Z T E =====================
		if (($facade->type ?? '') === 'zte') {
			// Mbledh eth->vlan nga payload (ethernet1..ethernet4)
			$pairs = [];
			foreach ([1, 2, 3, 4] as $eth) {
				$k = 'ethernet' . $eth;
				if (array_key_exists($k, $this->data) && $this->data[$k] !== null && $this->data[$k] !== '') {
					$v = (int)$this->data[$k];
					if ($v >= 1 && $v <= 4094) {
						$pairs[$eth] = $v;
					}
				}
			}

			if (empty($pairs)) {
				return ['success' => true, 'vendor' => 'zte', 'updated' => []];
			}

			// 1) Siguro service-port për çdo VLAN (idempotent)
			foreach ($pairs as $ethIndex => $vlan) {
				try {
					$this->createServicePortTelnet($this->olt, $this->model, (int)$vlan);
				} catch (\Throwable $e) {
					logger()->debug('ZTE SP ensure failed/ignored', [
						'iface' => (int)$interfaceindex,
						'onu'   => (int)$onuindex,
						'vlan'  => (int)$vlan,
						'err'   => $e->getMessage(),
					]);
				}
			}

			// 2) Vendos çdo UNI në ACCESS me VLAN-in përkatës (facade → ZTE)
			$results = [];
			foreach ($pairs as $ethIndex => $vlan) {
				try {
					$res = $facade->configHybridEthPort(
						(int)$interfaceindex,
						(int)$onuindex,
						[(int)$vlan],   // një VLAN → access (native=$vlan)
						(int)$ethIndex
					);
					$results[] = [
						'ethIndex' => (int)$ethIndex,
						'vlan'     => (int)$vlan,
						'result'   => $res,
					];
				} catch (\Throwable $e) {
					abort(422, "ZTE: Failed to set ETH{$ethIndex} VLAN {$vlan}: " . $e->getMessage());
				}
			}

			// 3) Refresh
			\App\Repositories\Action::dispatch('ManageOlt', [
				'model'  => $this->olt->id,
				'data'   => ['interfaceindex' => (int)$interfaceindex, 'onuindex' => (int)$onuindex],
				'action' => 'importOnu'
			])->delay(2);

			return [
				'success' => true,
				'vendor'  => 'zte',
				'updated' => $results
			];
		}

		// ===================== H U A W E I (si më parë) =====================
		$service_ports = collect($this->model->service_ports ?? []);
		[$dlSelected, $ulSelected] = $this->getSelectedTraficTable($facade);

		try {
			$vlansToCreate = collect([
				($this->data['ethernet1'] ?? null),
				($this->data['ethernet2'] ?? null),
				($this->data['ethernet3'] ?? null),
				($this->data['ethernet4'] ?? null),
			])->unique()->filter()->values()->all();

			foreach ($vlansToCreate as $newVlanFromAPI) {
				if ($service_ports->firstWhere('vlan', $newVlanFromAPI)) continue;
				$service_ports[] = $this->createServicePortForVlan(
					$facade, 'data', $interfaceindex, $onuindex, (int)$newVlanFromAPI, $dlSelected, $ulSelected
				);
			}

			if (($this->data['ethernet1'] ?? null) !== null) $facade->createVlanOnEth($interfaceindex, $onuindex, (int)$this->data['ethernet1'], 1);
			if (($this->data['ethernet2'] ?? null) !== null) $facade->createVlanOnEth($interfaceindex, $onuindex, (int)$this->data['ethernet2'], 2);
			if (($this->data['ethernet3'] ?? null) !== null) $facade->createVlanOnEth($interfaceindex, $onuindex, (int)$this->data['ethernet3'], 3);
			if (($this->data['ethernet4'] ?? null) !== null) $facade->createVlanOnEth($interfaceindex, $onuindex, (int)$this->data['ethernet4'], 4);
		} catch (\Throwable $th) {
			abort(422, $th->getMessage());
		}

		$host = $this->host . ":" . $this->snmpport;
		$ont_raw_ethernet_vlans = @snmp2_real_walk(
			$host, $this->readCommunity,
			"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.7." . $interfaceindex . "." . $onuindex,
			$this->timeout, $this->retry
		);
		$ethernetports = null;
		foreach ((array) $ont_raw_ethernet_vlans as $key => $value) {
			$ethernet_index = $this->arrayLastElement($key);
			$ethernetOperateStatus   = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.5."  . $interfaceindex . "." . $onuindex . "." . $ethernet_index, $this->timeout, $this->retry);
			$ethernetNegotiationMode = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.3."  . $interfaceindex . "." . $onuindex . "." . $ethernet_index, $this->timeout, $this->retry);
			$ethPortType             = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.21." . $interfaceindex . "." . $onuindex . "." . $ethernet_index, $this->timeout, $this->retry);
			$ethSpeed                = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.4."  . $interfaceindex . "." . $onuindex . "." . $ethernet_index, $this->timeout, $this->retry);
			$ethOnlineState          = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.22." . $interfaceindex . "." . $onuindex . "." . $ethernet_index, $this->timeout, $this->retry);

			$ethernetports[] = [
				'index' => $ethernet_index,
				'vlan_id' => clearSNMPResult($value),
				'status' => clearSNMPResult($ethernetOperateStatus),
				'ethernetNegotiationMode' => clearSNMPResult($ethernetNegotiationMode),
				'ethPortType' => clearSNMPResult($ethPortType),
				'ethSpeed' => clearSNMPResult($ethSpeed),
				'ethOnlineState' => clearSNMPResult($ethOnlineState)
			];
		}

		$this->model->fill([
			'service_ports' => $service_ports->values()->all(),
			'ethernetports' => $ethernetports
		])->saveQuietly();

		return ['success' => true, 'vendor' => 'huawei'];
	}

    protected function readServicePort()
    {
        $host = $this->host.":".$this->snmpport;

        $onuindex = $this->model->onuindex;
        $interfaceindex = $this->model->interfaceindex;
        $vlan = $this->model->provisionConfig['defaultDataVlan'];
        //snmpwalk -v2c -c ukOTnaG2DRU7 172.40.55.3 1.3.6.1.4.1.2011.5.14.5.5.1.7.4194313728.4.17.4294967295.4294967295.1.10

        if(!isset($onuindex) || !isset($interfaceindex)) {
            [$interfaceindex, $onuindex] = $this->getOnuIndexes();
        }

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);


        $servicePort1 = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.5.14.5.5.1.7.$interfaceindex.4.$onuindex.4294967295.4294967295.1.$vlan"));
       //     $rxOntSignal = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.$interfaceindex.$onuindex"));


        $data = [
            "servicePort1" => ((int)($servicePort1)) - 1,
        ];

        //$this->model->fill($data)->saveRelations();

        return $data;
    }

    protected function readOnuServicePort()
    {
        $board = $this->model->board;
        $port = $this->model->port;
        $onuindex = $this->model->onuindex;

        abort_if(!isset($board) || !isset($port) || !isset($onuindex), 422, "Couldn't fetch required parameters from ONU for unprovision!");

        $telnet = new Telnet($this->olt, $this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("display service-port port 0/$board/$port ont $onuindex", $connection);
        sleep(1);
        if(Str::endsWith(trim($connection), ":")) {
            $telnet->DoCommand('', $connection);
            sleep(1);
        }
        $exploded = explode("\r\n", $connection);

        $servicePorts = [];
        foreach ($exploded as $key => $exp) {
            $trimmed = trim($exp);

            $str = Str::before($trimmed, " ");
            if(is_numeric($str)) {
                $servicePorts[] = $str;
            }
        }

        $telnet->Disconnect();

        if(empty($servicePorts)) {
            abort(422, "Could not fetch the service ports of this onu!");
        }

        $this->model->fill([
            "freeserviceid" => $servicePorts[0] ?? null,
            "freeserviceid2" => $servicePorts[1] ?? null
        ])->saveRelations();

        return $servicePorts;
    }

    protected function unprovision()
    {
        return (new OltFacade($this->model, $this->olt))->unprovision($this->olt, $this->model);
    }

    protected function readStatus()
    {
        return (new OltFacade($this->model, $this->olt))->readStatus($this->model, $this->olt);
    }

    protected function readStatusOnly()
    {
        $data = [];
        $command = $this->data['command'] ?? null;
        abort_if(
            ! in_array($command, ["optical-info", "ont-info", "catv-port", "eth-port", "register-info", "mac-address", "wan-info"]),
            422, "Invalid command option. Please specify a valid command."
        );
        $servicePort = $this->data['service_port'] ?? 0;
        abort_if($command == 'mac-address' && empty($servicePort), 422, 'Service port is not valid.');

        $onuindex = $this->model->onuindex;
        $board = $this->model->board;
        $port = $this->model->port;

        $telnetPort = $this->olt->telnet_port ? $this->olt->telnet_port : 23;
        $file = storage_path('Telnet/hwGetOneStatus.sh');
        exec("$file {$this->olt->olt_ip} $telnetPort {$this->olt->telnet_username} \"{$this->olt->telnet_password}\" 0 $board $port $onuindex $servicePort $command", $data);

        $lastKey = array_key_last($data);
        if (Str::of($data[$lastKey] ?? '')->endsWith(')#')) {
            unset($data[$lastKey]);
        }
        return array_values($data);
    }

    protected function handleSave()
    {
        $telnet = new Telnet($this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("snmp-agent community read $this->readCommunity", $connection);
        $telnet->DoCommand('', $connection);

        $telnet->DoCommand("snmp-agent community write $this->writeCommunity", $connection);
        $telnet->DoCommand('', $connection);

        $telnet->Disconnect();
    }

    protected function arrayLastElement($string, $c = 1)
    {
        $e = explode(".", $string);
        return $e[count($e)-$c];
    }

    protected function snToRaw($sn)
    {
        $rawsn = bin2hex(substr($sn, 0, 4)).substr($sn, 4, 50);
        return (rtrim(chunk_split(substr($rawsn,-50),2,' '),' '))." ";
    }

    protected function getOnuIndexes()
    {
        $host = $this->host.":".$this->snmpport;

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        $result = snmp2_real_walk($host, $this->readCommunity, ".1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", 100000, 2);
        $result = clearSNMPResult($result);

        $sn = $this->model->sn;
        $rawsn = $this->snToRaw($sn);

        foreach ($result as $key => $value) {
            if($value == $rawsn) {
                $onuindex = $this->arrayLastElement($key);
                $interfaceindex = $this->arrayLastElement($key, 2);
                // $this->model->fill([
                //     "onuindex" => $onuindex,
                //     "interfaceindex" => $interfaceindex
                // ])->saveRelations();
                return [$interfaceindex, $onuindex];
            }
        }

        abort(422, "Couldn't find ONU index and Interface index!");
    }

    protected function getFreeIndex()
    {
        $telnet = new Telnet($this->olt, $this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);
        $telnet->DoCommand('display ont-srvprofile gpon all', $connection);
        sleep(1);
        $telnet->DoCommand('', $connection);
        $string = $connection;

        $telnet->Disconnect();

        $exploded = explode("\r\n", $string);

        $indexes = [];
        foreach ($exploded as $exp) {
            $trimmed = trim($exp);

            $str = Str::before($trimmed, " ");
            if(!is_numeric($str)) continue;
            $indexes[] = $str;
        }

        for ($i=0; $i < 1024; $i++) {
            if(in_array($i, $indexes)) continue;

            $freeIndex = $i;
            break;
        }

        abort_if(!isset($freeIndex), 422, "Couldn't find a free slot for ONU Type creation! Olt: {$this->olt->id}");

        return $freeIndex;
    }

    protected function setWifiPass()
    {
        abort_if(empty($this->data) || !isset($this->data['value']), 422, "Given paramaters are not valid!");

        $genie = new GenieAcs;

        $device = $this->model->fresh();

        $response = $genie->setWifiPass($device, $this->data['value']);

        abort_if(empty($response), 422, "Could not modify the Wifi Password!");

        return true;
    }

    protected function setWifiSSID()
    {
        abort_if(empty($this->data) || !isset($this->data['value']), 422, "Given paramaters are not valid!");

        $genie = new GenieAcs;

        $device = $this->model->fresh();

        $response = $genie->setWifiSSID($device, $this->data['value']);

        abort_if(empty($response), 422, "Could not modify the Wifi SSID!");

        return true;
    }

    protected function getWifiPass()
    {
        $genie = new GenieAcs;

        $device = $this->model->fresh();

        $response = $genie->getWifiPass($device);

        abort_if(empty($response), 422, "Could not fetch Wifi Password!");

        $value = $this->recursiveFind((array)$response, "_value");

        abort_if($value === null, 422, "Could not fetch Wifi Password!");

        return $value;
    }

    protected function getWifiSSID()
    {
        $genie = new GenieAcs;

        $device = $this->model->fresh();

        $response = $genie->getWifiSSID($device);

        abort_if(empty($response), 422, "Could not fetch Wifi SSID!");

        $value = $this->recursiveFind((array)$response, "_value");

        abort_if($value === null, 422, "Could not fetch Wifi SSID!");

        return $value;
    }

    protected function recursiveFind(array $haystack, $needle)
    {
        $iterator  = new \RecursiveArrayIterator($haystack);
        $recursive = new \RecursiveIteratorIterator(
            $iterator,
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($recursive as $key => $value) {
            if ($key === $needle) {
                return $value;
            }
        }
    }

    public function syncOnuSmartOlt()
    {
        $sub = $this->model->getLoadedRelation("subscription", true);
        abort_if(empty($sub), 422, "Subscription not found!");

        $nextDate = getNextInvoiceDateWithGrace($sub);

        if ($nextDate && $nextDate > now()) {
            updateInternetDeactivation($this->model->name, $sub, $nextDate, "internet/onu");
            $this->enableOnu();
        } else {
            removeInternetDeactivation($this->model->name);
            $this->disableOnu();
        }
    }

    public function enableOnu()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        $response = $smartolt->enable($mac);
    }

    public function disableOnu()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        $response = $smartolt->disable($mac);
    }

    public function getStatus()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->getStatus($mac);
    }

    public function adminState()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->adminState($mac);
    }

    public function onuSignal()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->onuSignal($mac);
    }

    public function onuDetails()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->onuDetails($mac);
    }

    public function onuFullStatus()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->onuFullStatus($mac);
    }

    public function runningConfig()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->runningConfig($mac);
    }

    public function onuCatvStatus()
    {
        $mac = $this->model->name;
        $smartolt = new Smartolt();
        return $smartolt->onuCatvStatus($mac);
    }

    public function getCompatibility()
    {
        return OltFacade::getCompatibility($this->model);
    }

    public function fakeOnuData($type)
    {
        $readLiveSignal = [
            'status' => 1,
            'lastdowncause' => 2,
            'lastDyingGaspTime' => null,
            'cattv' => 1,
            'rxontsignal' => 2340,
            'rxoltsignal' => 10345,
            'cattvpower' => null,
        ];

        $readOnuSnmp = [
            "description" => "GPON0/1:1",
            "alias" => "",
            "type" => "GPON",
            "olt_uptime" => "17 days, 12:03:57.3",
            "index" => 1,
            "shelf_no" => 0,
            "board" => 1,
            "port" => 1,
            "ponuptime" => 0,
            "rangemin" => 0,
            "rangemax" => 20,
            "adminstatus" => 1,
            "status" => 1,
            "txpower" => 6.7,
            "onu_qty_in_interface" => 3,
            "ont_registered_in_interface" => [
                [
                    "interfaceindex" => 1,
                    "onuindex" => 1,
                    "sn" => "",
                    "rawsn" => "",
                    "ont_description" => "GPON0/1:1",
                    "ont_type" => "GPON0/1:1",
                    "ont_profile" => "AlbiSmart_PON",
                    "ethernetports" => [
                        [
                            "index" => "1",
                            "vlan_id" => "1",
                            "status" => "1",
                            "ethernetNegotiationMode" => "autoneg(3)",
                            "ethPortType" => "ge(34)",
                            "ethSpeed" => "autoneg(4)",
                            "ethOnlineState" => "Enabled"
                        ],
                        [
                            "index" => "2",
                            "vlan_id" => "1",
                            "status" => "1",
                            "ethernetNegotiationMode" => "autoneg(3)",
                            "ethPortType" => "ge(34)",
                            "ethSpeed" => "autoneg(4)",
                            "ethOnlineState" => "Enabled"
                        ],
                        [
                            "index" => "3",
                            "vlan_id" => "1",
                            "status" => "1",
                            "ethernetNegotiationMode" => "autoneg(3)",
                            "ethPortType" => "ge(34)",
                            "ethSpeed" => "autoneg(4)",
                            "ethOnlineState" => "Enabled"
                        ],
                        [
                            "index" => "4",
                            "vlan_id" => "1",
                            "status" => "1",
                            "ethernetNegotiationMode" => "autoneg(3)",
                            "ethPortType" => "ge(34)",
                            "ethSpeed" => "autoneg(4)",
                            "ethOnlineState" => "Enabled"
                        ]
                    ],
                    "ipConfigInfo" => [
                        [
                            "ipIndex" => "0",
                            "ipConfigMode" => "DHCP",
                            "ipAddress" => "0.0.0.0",
                            "name" => "IP_WAN",
                            "connection_Status" => "Connected",
                            "uptime" => "0h 0m 0s",
                            "nat_enabled" => false,
                            "vlan_id" => "1",
                            "subnet_mask" => "255.255.248.0",
                            "default_gateway" => "0.0.0.0",
                            "dns_servers" => "1.1.1.1,8.8.8.8",
                            "mac_address" => "00:11:22:33:44:55",
                            "max_mtu" => "1500",
                            "ipv6Address" => "0.0.0.0"
                        ]
                    ],
                    "ont_temperature" => "43",
                    "ont_distance" => null,
                    "macAddresses" => "0",
                    "OntOpticalDdmVoltage" => "33",
                    "uptime" => "0h 0m 0s",
                    "outage_score" => "99%",
                    "cpu_usage" => "1%",
                    "throu" => "1%",
                    "memory_usage" => "1%",
                    "throughput_rx" => "1.66 kbps",
                    "throughput_tx" => "2.66 kbps",
                    "experience" => "100%"
                ]
            ],
            "ont_logs" => [
                [
                    "log_index" => 0,
                    "uptime" => "2024-11-06 17:09:42+02:00",
                    "downtime" => "",
                    "downcause" => 255
                ]
            ],
            "updated_at" => "2025-04-02 14:47:23"
        ];

        switch ($type) {
            case '1':
                return $readLiveSignal;
            case '2':
                return $readOnuSnmp;
            default:
                return null;
        }
    }

    /**
     * The response of the action.
     * @return mixed
     */
    public function response()
    {
        return $this->response;
    }

    public function hexToString($hex)
    {
        $hex = str_replace([' ', "\r", "\n"], '', $hex);
        return hex2bin($hex);
    }
}
