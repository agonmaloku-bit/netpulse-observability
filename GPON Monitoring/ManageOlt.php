<?php

namespace App\Actions\Internet;

use Exception;
use App\AppModel;
use App\Jobs\Action;
use App\Protocols\Telnet;
use Illuminate\Support\Str;
use App\Protocols\OltFacade;
use MongoDB\BSON\UTCDateTime;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Queue\Middleware\WithoutOverlapping;


class ManageOlt extends Action
{
    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 900;
    public $queue = "monitoring";

    protected $oltData = [];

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
        'hwGponDeviceOltControlAutofindOntEnable' => ".1.3.6.1.4.1.2011.6.128.1.1.2.21.1.4",
        'ponuptime' => ".1.3.6.1.2.1.2.2.1.9",
        'ifdescr' => "1.3.6.1.2.1.2.2.1.2",
        'iftype' => "1.3.6.1.2.1.2.2.1.3",
        'uplinkmtu' => ".1.3.6.1.2.1.2.2.1.4",
        // old replaced with zte implementation.
        // 'vlans' => ".1.3.6.1.4.1.2011.5.6.1.1.1.2",
        'vlans' => ".1.3.6.1.2.1.17.7.1.4.3.1",
        'uplinktype' => ".1.3.6.1.4.1.2011.5.14.1.4.1.5",
        'hwSlotOperStatus' => "1.3.6.1.4.1.2011.6.3.3.2.1.8",

    ];

    private $response;
    private $snmptimeout = 2000000;
    private $retry = 3;

    private $methods = [
        'fetchOltData' => 'fetchOltData',
        'readCards' => 'readOltCards',
        'readPon' => 'readPon',
        'checkExistOnu' => 'checkExistOnu',
        'checkNewOnu' => 'checkNewOnu',
        'checkPonPort' => 'checkPonPort',
        'importOnu' => 'importOnu',
        'readUplink' => 'readUplink',
        'configureUplink' => 'configureUplink',
        'undoUplinkConfiguration' => 'undoUplinkConfiguration',
        'readVlan' => 'readVlan',
        'fetchVoip' => 'fetchVoip',
        'createVoip' => 'createVoip',
        'updateVoip' => 'updateVoip',
        'deleteVoip' => 'deleteVoip',
        'createVlan' => 'createVlan',
        'updateVlan' => 'updateVlan',
        'deleteVlan' => 'deleteVlan',
        'createVoipProfile' => 'createVoipProfile',
        'updateVoipProfile' => 'updateVoipProfile',
        'deleteVoipDelete' => 'deleteVoipDelete',
        'createtr69ProfileProfile' => 'createtr69ProfileProfile',
        'updatetr69ProfileProfile' => 'updatetr69ProfileProfile',
        'deletetr69ProfileDelete' => 'deletetr69ProfileDelete',
        'createMngIp' => 'createMngIp',
        'updateMngIp' => 'updateMngIp',
        'deleteMngIp' => 'deleteMngIp',
        'configurePonPort' => 'configurePonPort',
        'enablePonPorts' => 'enablePonPorts',
        'enablePonAutoFind' => 'enablePonAutoFind',
        'confirmCard' => 'confirmCard',
        'migrate' => 'migrate',
        'importServicePortsByTelnet' => 'importServicePortsByTelnet',
        'processOltList' => 'processOltList'
    ];

    public $model;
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
        $this->setDocument("backbone/olts", $model);
    }

    /**
     * Execute the action.
     *
     * @return void
     */
    public function handle()
    {
        $this->model = $this->findOrFail("backbone/olts", $this->model);

        abort_if(!isset($this->methods[$this->action]), 422, 'Method not found!');

        // $this->handleTelnetConnection($model);

        // $this->handleSNMPConnection($model);

        $this->host = $this->model->olt_ip;
        $this->telnetport = $this->model->telnet_port;
        $this->username = $this->model->telnet_username;
        $this->password = $this->model->telnet_password;
        $this->snmpport = $this->model->snmp_port;
        $this->readCommunity = $this->model->snmp_readonly_community;
        $this->writeCommunity = $this->model->snmp_readwrite_community;

        $this->response = call_user_func(array($this, $this->methods[$this->action]));
    }

    protected function migrate()
    {
        abort_if(alreadyTriggered("onu-migration-{$this->model->id}", 600), 422, "OLT Migration is still processing!");

        Artisan::queue('migrate:onu', [
            '--olt' => $this->model->id
        ])->onQueue('high');

        return true;
    }

    protected function fetchOltData()
    {
        $methods = $this->methods;
        unset($methods['fetchOltData']);

        $response = [];
        foreach ($methods as $key => $value) {
            if(!Str::startsWith($key, "read")) continue;

            $response[$key] = call_user_func(array($this, $methods[$key]));
        }

        return $response;
    }

    protected function fetchVoip()
    {
        $telnet = new Telnet($this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('display ont-sipagent-profile all', $connection);

        $telnet->DoCommand('', $connection);

        $data = $connection;

        abort_if(Str::contains($connection, "Failure"), 422, "There was an error!");

        $telnet->Disconnect();

        return $data;
    }

    protected function createMngIp()
    {
        abort_if(empty($this->data), 422, "Payload is empty, could not create Management IP!");

        $config = $this->model->configurations['mngip'] ?? [];

        $data = $this->data;

        $data['created_at'] = (string)now();
        $data['updated_at'] = (string)now();

        $data['id'] = (string)(new \MongoDB\BSON\ObjectID());
        $config[] = $data;

        $this->model->fill([
            "configurations.mngip" => $config
        ])->saveRelations();

        return true;
    }

    protected function updateMngIp()
    {
        abort_if(empty($this->data) || empty($this->data['id']), 422, "Payload is empty, could not update Management IP!");

        $data = $this->data;

        $config = $this->model->configurations['mngip'] ?? [];
        foreach ($config as $key => $value) {
            if($value['id'] == $data['id']) {
                $config[$key] = $data;
                $config[$key]['id'] = $data['id'];
                $config[$key]['updated_at'] = (string)now();
            }
        }

        $this->model->fill([
            "configurations.mngip" => $config
        ])->saveRelations();

        if(isset($key)) return $config[$key];
    }

    protected function deleteMngIp()
    {
        abort_if(empty($this->data) || empty($this->data['id']), 422, "Payload is empty, could not delete Management IP!");

        $data = $this->data;

        $config = $this->model->configurations['mngip'] ?? [];
        foreach ($config as $key => $value) {
            if($value['id'] == $data['id']) {
                $index = $key;
            }
        }
        abort_if(!isset($index), 422, "Management IP profile does not exist!");

        unset($config[$index]);

        $this->model->fill([
            "configurations.mngip" => array_values($config)
        ])->saveRelations();

        return true;
    }

    protected function createVlan()
    {
        abort_if(empty($this->data), 422, "Payload is empty, could not create Vlan Profile!");

        $config = $this->model->configurations['vlan'] ?? [];

        $data = $this->data;
        $config = $this->model->configurations['vlan'] ?? [];
        foreach ($config as $key => $value) {
            if($value['index'] == $data['index']) {
                abort(422, 'Vlan already exists.');
            }
        }
        $data['created_at'] = (string)now();
        $data['updated_at'] = (string)now();

        $config[] = $data;

        $huawei = new OltFacade($this->model, $this->model);

        $huawei->createOltVlan((int)$data['index'], $data['value'] ?? null);

        $this->model->fill([
            "configurations.vlan" => $config
        ])->saveRelations();

        return true;
    }

    /**
     * @throws \Throwable
     */
    protected function updateVlan()
    {
        abort_if(empty($this->data) || empty($this->data['index']), 422, "Payload is empty, could not update Vlan Profile!");

        $data = $this->data;

        $oldConfig = null;
        $config = $this->model->configurations['vlan'] ?? [];
        foreach ($config as $key => $value) {
            if($value['index'] == $data['index']) {
                $oldConfig = $value;
                $config[$key] = $data;
                $config[$key]['index'] = $data['index'];
                $config[$key]['updated_at'] = (string)now();
            }
        }


        $huawei = new OltFacade($this->model, $this->model);
        /** @var \App\Protocols\HuaweiOLT $huawei */

        $huawei->createOltVlan((int)$data['index'], $data['value'] ?? null);


        $index = $data['index'];
        $table = collect($this->model->configurations['ipTrafficTable'] ?? [])
            ->firstWhere('service_id', "defaultvlan-{$index}");

        if ($table) {
            if (! empty($this->data['download']) && ($oldConfig['download'] ?? null) != $this->data['download']) {
                $huawei->modifyIpTrafficTable(
                    $table['download']['name'],
                    $table['download']['name'],
                    $this->data['download'],
                    $this->data['download'],
                    $this->data['download'],
                    $this->data['download']
                );
            }

            if (! empty($this->data['upload']) && ($oldConfig['upload'] ?? null) != $this->data['upload']) {
                $huawei->modifyIpTrafficTable(
                    $table['upload']['name'],
                    $table['upload']['name'],
                    $this->data['upload'],
                    $this->data['upload'],
                    $this->data['upload'],
                    $this->data['upload']
                );
            }
        }

        // update speed.
        $this->model->fill([
            "configurations.vlan" => $config
        ])->saveRelations();

        if(isset($key)) return $config[$key];
    }

    protected function deleteVlan()
    {
        abort_if(empty($this->data) || empty($this->data['index']), 422, "Payload is empty, could not delete Vlan Profile!");

        $data = $this->data;

        $config = $this->model->configurations['vlan'] ?? [];
        foreach ($config as $key => $value) {
            if($value['index'] == $data['index']) {
                $index = $key;
            }
        }
        abort_if(!isset($index), 422, "Vlan profile does not exist!");

        unset($config[$index]);

        $huawei = new OltFacade($this->model, $this->model);
        $huawei->removeOltVlan((int)$data['index']);

        $this->model->fill([
            "configurations.vlan" => array_values($config)
        ])->saveRelations();

        return true;
    }

    protected function createVoip()
    {
        $this->validate([
            'profile_name' => 'required|string|max:128',
            'registrar_server' => 'required|string|max:255',
            'registrar_server_port' => 'required|numeric|min:1|max:65535',
            'outbound_server' => 'required|string|max:255',
            'outbound_server_port' => 'required|numeric|min:1|max:65535',
            'proxy_server' => 'required|string|max:255',
            'proxy_server_port' => 'required|numeric|min:1|max:65535',
        ]);

        $data = array_map(fn($v) => is_string($v) ? $this->sanitizeTelnet($v) : $v, $this->data);

        $telnet = new Telnet($this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("ont-sipagent-profile add profile-name {$data['profile_name']} server-uri {$data['registrar_server']} server-port {$data['registrar_server_port']} outbound-server {$data['outbound_server']} outbound-server-port {$data['outbound_server_port']} proxy-server {$data['proxy_server']} proxy-server-port {$data['proxy_server_port']}", $connection);

        $telnet->DoCommand('', $connection);

        abort_if(Str::contains($connection, "Failure"), 422, "There was an error!");

        $telnet->Disconnect();

        $onutypeConfig = $this->model->configurations['voip'] ?? [];

        $data['id'] = (string)(new \MongoDB\BSON\ObjectID());
        $data['created_at'] = (string)now();
        $data['updated_at'] = (string)now();

        $onutypeConfig[] = $data;

        $this->model->fill([
            "configurations.voip" => $onutypeConfig
        ])->saveRelations();

        return $data;
    }

    protected function importServicePortsByTelnet()
    {
        $huawei = new \App\Protocols\OltFacade($this->model);

        $response = $huawei->importServicePortsByTelnet($this->model);

        return $response;
    }

    protected function updateVoip()
    {
        $this->validate([
            'id' => 'required|string',
            'profile_name' => 'required|string|max:128',
            'registrar_server' => 'required|string|max:255',
            'registrar_server_port' => 'required|numeric|min:1|max:65535',
            'outbound_server' => 'required|string|max:255',
            'outbound_server_port' => 'required|numeric|min:1|max:65535',
            'proxy_server' => 'required|string|max:255',
            'proxy_server_port' => 'required|numeric|min:1|max:65535',
        ]);

        $data = array_map(fn($v) => is_string($v) ? $this->sanitizeTelnet($v) : $v, $this->data);

        $telnet = new Telnet($this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("ont-sipagent-profile modify profile-name {$data['profile_name']} server-uri {$data['registrar_server']} server-port {$data['registrar_server_port']} outbound-server {$data['outbound_server']} outbound-server-port {$data['outbound_server_port']} proxy-server {$data['proxy_server']} proxy-server-port {$data['proxy_server_port']}", $connection);

        $telnet->DoCommand('', $connection);
        abort_if(Str::contains($connection, "Failure"), 422, "There was an error!");

        $telnet->Disconnect();

        $onutypeConfig = $this->model->configurations['voip'] ?? [];
        foreach ($onutypeConfig as $key => $value) {
            if($value['id'] == $data['id']) {
                $onutypeConfig[$key] = $data;
                $onutypeConfig[$key]['id'] = $data['id'];
                $onutypeConfig[$key]['updated_at'] = (string)now();
            }
        }

        $this->model->fill([
            "configurations.voip" => $onutypeConfig
        ])->saveRelations();

        if(isset($key)) return $onutypeConfig[$key];
    }

    protected function deleteVoip()
    {
        abort_if(empty($this->data) || empty($this->data['id']), 422, "Payload is empty, could not delete Voip Profile!");

        $data = $this->data;

        $onutypeConfig = $this->model->configurations['voip'] ?? [];
        foreach ($onutypeConfig as $key => $value) {
            if($value['id'] == $data['id']) {
                $index = $key;
            }
        }
        abort_if(!isset($index), 422, "Voip profile does not exist!");

        $telnet = new Telnet($this->model);

        $connection = $telnet->Connect();

        $telnet->DoCommand('enable', $connection);

        $telnet->DoCommand('scroll 512', $connection);

        $telnet->DoCommand('config', $connection);

        $telnet->DoCommand("ont-sipagent-profile del profile-id {$onutypeConfig[$index]['profile_name']}", $connection);
        $telnet->DoCommand('', $connection);

        abort_if(Str::contains($connection, "Failure"), 422, "There was an error!");

        $telnet->Disconnect();

        unset($onutypeConfig[$index]);

        $this->model->fill([
            "configurations.voip" => array_values($onutypeConfig)
        ])->saveRelations();

        return true;
    }
    protected function createVoipProfile()
    {
        abort_if(empty($this->data), 422, "Payload is empty, could not create Profile!");

        $config = $this->model->configurations['voipProfile'] ?? [];

        $data = $this->data;

        $config = $this->model->configurations['voipProfile'] ?? [];
        foreach ($config as $key => $value) {
            if($value['profile_name'] == $data['profile_name']) {
                abort(422, 'Voip Profile already exists.');
            }
        }


        $data['created_at'] = (string)now();
        $data['updated_at'] = (string)now();

        $config[] = $data;

        $this->model->fill([
            "configurations.voipProfile" => $config
        ])->saveRelations();

        return true;
    }

    protected function updateVoipProfile()
    {
        abort_if(empty($this->data) || empty($this->data['profile_name']), 422, "Payload is empty, could not update Profile!");

        $data = $this->data;

        $config = $this->model->configurations['voipProfile'] ?? [];
        foreach ($config as $key => $value) {
            if($value['profile_name'] == $data['profile_name']) {
                $config[$key] = $data;
                $config[$key]['updated_at'] = (string)now();
            }
        }

        $this->model->fill([
            "configurations.voipProfile" => $config
        ])->saveRelations();

        if(isset($key)) return $config[$key];
    }

    protected function deleteVoipDelete()
    {
        abort_if(empty($this->data) || empty($this->data['profile_name']), 422, "Payload is empty, could not delete Profile!");

        $data = $this->data;

        $config = $this->model->configurations['voipProfile'] ?? [];
        foreach ($config as $key => $value) {
            if($value['profile_name'] == $data['profile_name']) {
                unset($config[$key]);
            }
        }

        $this->model->fill([
            "configurations.voipProfile" => array_values($config)
        ])->saveRelations();

        return true;
    }


    protected function createtr69ProfileProfile()
    {
        $this->validate([
            'profileNameTr069' => 'required|string|max:128',
            'ip' => 'required|string|ip',
            'port' => 'required|numeric|min:1|max:65535',
            'username' => 'required|string|max:128',
            'password' => 'required|string|max:128',
        ]);

        $data = $this->data;

        $config = $this->model->configurations['tr069OltProfiles'] ?? [];
        foreach ($config as $key => $value) {
            if($value['profileNameTr069'] == $data['profileNameTr069']) {
                abort(422, 'tr69 Profile already exists.');
            }
        }

        $data['created_at'] = (string)now();
        $data['updated_at'] = (string)now();

        $huawei = new OltFacade($this->model, $this->model);

        $huawei->createTR069OltProfiles(
            $data['profileNameTr069'],
            $data['ip'],
            $data['port'],
            $data['username'],
            $data['password']
        );
        $config[] = $data;

        $this->model->fill([
            "configurations.tr069OltProfiles" => $config
        ])->saveRelations();

        return true;
    }

    protected function updatetr69ProfileProfile()
    {
        $this->validate([
            'profileNameTr069' => 'required|string|max:128',
            'ip' => 'required|string|ip',
            'port' => 'required|numeric|min:1|max:65535',
            'username' => 'required|string|max:128',
            'password' => 'required|string|max:128',
        ]);

        $data = $this->data;

        $config = $this->model->configurations['tr069OltProfiles'] ?? [];
        $selectedKey = null;
        foreach ($config as $key => $value) {
            if($value['profileNameTr069'] == $data['profileNameTr069']) {
                $selectedKey = $key;
                $config[$key] = $data;
                $config[$key]['updated_at'] = (string)now();
            }
        }

        $huawei = new OltFacade($this->model, $this->model);

        $huawei->removeTR069OltProfiles($data['profileNameTr069']);
        $huawei->createTR069OltProfiles(
            $data['profileNameTr069'],
            $data['ip'],
            $data['port'],
            $data['username'],
            $data['password']
        );

        $this->model->fill([
            "configurations.tr069OltProfiles" => $config
        ])->saveRelations();

        if(isset($key)) return $config[$key];
    }

    protected function deletetr69ProfileDelete()
    {
        abort_if(empty($this->data) || empty($this->data['profileNameTr069']), 422, "Payload is empty, could not delete tr69Profile!");

        $data = $this->data;

        $config = $this->model->configurations['tr069OltProfiles'] ?? [];
        foreach ($config as $key => $value) {
            if($value['profileNameTr069'] == $data['profileNameTr069']) {
                unset($config[$key]);
            }
        }

        $huawei = new OltFacade($this->model, $this->model);

        $huawei->removeTR069OltProfiles($data['profileNameTr069']);

        $this->model->fill([
            "configurations.tr069OltProfiles" => array_values($config)
        ])->saveRelations();

        return true;
    }


    protected function readVlan()
    {
        $host = $this->host.":".$this->snmpport;

        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        try {
            $result = snmp2_real_walk($host, $this->readCommunity, $this->oid['vlans']);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        $result = $this->clearSNMPResult($result);

        foreach ($result ?? [] as $key => $value) {
            $theindex = $this->arrayLastElement($key);
            if($theindex == "1") continue;

            $data[] = [
                "index" => $theindex,
                "value" => $value,
                "updated_at" => (string)now()
            ];
        }

        $this->model->fill([
            'content.vlan' => $data
        ])->saveRelations();

        return $data;
    }

    protected function readOltCards()
    {
        return (new OltFacade($this->model, $this->model))
            ->readOltCards($this->model);
    }

    protected function readPon()
    {
        return (new OltFacade($this->model, $this->model))
            ->readPon($this->model);
    }

    public function configurePonPort()
    {
        $this->validate([
            'theindex' => 'required|numeric',
            'adminstatus' => 'required|numeric|in:1,2',
            'rangemin' => 'required|numeric',
            'rangemax' => 'required|numeric',
            'alias' => 'required|string|max:255',
            'AutofindOntEnable' => 'required|numeric|in:1,2',
        ]);

        $host = $this->host.":".$this->snmpport;

        $theindex = $this->data['theindex'];

        $adminstatus = $this->data['adminstatus'];
        $rangemin = $this->data['rangemin'];
        $rangemax = $this->data['rangemax'];
        $alias = $this->data['alias'];
        $autofindOntEnable = $this->data['AutofindOntEnable'];

        @snmp2_set($host, $this->writeCommunity, $this->oid['adminstatus'].".".$theindex, 'i', $adminstatus, $this->snmptimeout, $this->retry);
        @snmp2_set($host, $this->writeCommunity, $this->oid['rangemin'].".".$theindex, 'i', $rangemin, $this->snmptimeout, $this->retry);
        @snmp2_set($host, $this->writeCommunity, $this->oid['rangemax'].".".$theindex, 'i', $rangemax, $this->snmptimeout, $this->retry);
        @snmp2_set($host, $this->writeCommunity, $this->oid['ifalias'].".".$theindex, 's', $alias, $this->snmptimeout, $this->retry);
        @snmp2_set($host, $this->writeCommunity, $this->oid['hwGponDeviceOltControlAutofindOntEnable'].".".$theindex, 'i', $autofindOntEnable, $this->snmptimeout, $this->retry);
    }

    public function enablePonPorts()
    {
        $host = $this->host.":".$this->snmpport;


        try {
            $result = snmp2_real_walk($host, $this->readCommunity, $this->oid['iftype'], $this->snmptimeout, $this->retry);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        $result = $this->clearSNMPResult($result);

        foreach ($result as $key => $value) {
            if(!str_contains($value, "250")) continue;

            $theindex = $this->arrayLastElement($key);

            @snmp2_set($host, $this->writeCommunity, $this->oid['adminstatus'].".".$theindex, 'i', 1, $this->snmptimeout, $this->retry);
        }
    }

    /**
	* Detect vendor (zte / huawei) automatically from the OLT record.
	*/
	protected function detectVendor(): string
	{
		// Prefer the explicit vendor field if it exists
		$hint = strtolower(trim((string)($this->model->vendor ?? '')));

		// If vendor is missing, fall back to the model string (ex: "ZTE C320", "Huawei MA5800-X2")
		if ($hint === '') {
			$hint = strtolower(trim((string)($this->model->model ?? '')));
		}

		// Last fallback: OLT name
		if ($hint === '') {
			$hint = strtolower(trim((string)($this->model->name ?? '')));
		}

		// ZTE detection
		if (str_contains($hint, 'zte') || str_contains($hint, 'c320') || str_contains($hint, 'c600')) {
			return 'zte';
		}

		// Huawei detection
		if (
			str_contains($hint, 'huawei') ||
			str_contains($hint, 'ma5800') ||
			str_contains($hint, 'ma5600')
		) {
			return 'huawei';
		}

		// Default vendor
		return 'huawei';
	}

    public function enablePonAutoFind()
	{
		// Detect vendor dynamically
		$vendor = $this->detectVendor();

		if ($vendor === 'zte') {
			// ZTE → disable autolearning (value = 2)
			$res = $this->enablePonAutoFindZte();
		} else {
			// Huawei → enable auto-finding (value = 1)
			$res = $this->enablePonAutoFindHuawei();
		}

		$res['vendor'] = $vendor;
		return $res;
	}

	protected function enablePonAutoFindHuawei(): array
	{
		$host = $this->host . ":" . $this->snmpport;

		if (empty($this->oid['iftype']) || empty($this->oid['hwGponDeviceOltControlAutofindOntEnable'])) {
			abort(422, "Missing required OIDs for Huawei (iftype / hwGponDeviceOltControlAutofindOntEnable).");
		}

		try {
			$walkRaw = snmp2_real_walk($host, $this->readCommunity, $this->oid['iftype'], $this->snmptimeout, $this->retry);
		} catch (\Throwable $e) {
			abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
		}
		if (!$walkRaw || !is_array($walkRaw)) {
			abort(422, "SNMP walk returned no rows for ifType.");
		}

		$walk = $this->clearSNMPResult($walkRaw);

		$gponIdx = [];
		foreach ($walk as $oidWithIndex => $val) {
			if (!preg_match('/(-?\d+)\s*$/', (string)$val, $m)) continue;
			if ((int)$m[1] !== 250) continue; // GPON

			$idx = $this->arrayLastElement($oidWithIndex);
			if ($idx === '' || $idx === null) {
				$idx = substr($oidWithIndex, strrpos($oidWithIndex, '.') + 1);
			}
			if ($idx === '' || $idx === false || $idx === null) continue;
			$gponIdx[] = (string)$idx;
		}

		$changed = [];
		$errors  = [];

		foreach ($gponIdx as $idx) {
			$ok = @snmp2_set(
				$host,
				$this->writeCommunity,
				$this->oid['hwGponDeviceOltControlAutofindOntEnable'] . '.' . $idx,
				'i',
				1,
				$this->snmptimeout,
				$this->retry
			);
			if ($ok === false) $errors[] = $idx; else $changed[] = $idx;
		}

		return [
			'status'  => empty($errors) ? 'ok' : 'partial',
			'changed' => $changed,
			'errors'  => $errors,
		];
	}

	protected function enablePonAutoFindZte(): array
	{
		$host = $this->host . ":" . $this->snmpport;

		// ZTE-AN-GPON-SERVICE-MIB::zxAnGponSrvPonAutoLearning (1=enabled, 2=disabled)
		$baseOid = $this->oid['zxAnGponSrvPonAutoLearning']
			?? '1.3.6.1.4.1.3902.1082.500.10.2.2.3.1.2';

		try {
			$walk = snmp2_real_walk(
				$host,
				$this->readCommunity,
				$baseOid,
				$this->snmptimeout,
				$this->retry
			);
		} catch (\Throwable $e) {
			abort(422, "Could not connect to OLT, please check the given IP and credentials!");
		}

		if (!$walk || !is_array($walk)) {
			abort(422, "SNMP walk returned no rows for ZTE PON AutoLearning.");
		}

		$changed = [];
		foreach ($walk as $oidWithIndex => $rawVal) {

			// extract int value
			if (!preg_match('/(-?\d+)\s*$/', trim((string)$rawVal), $m)) continue;
			$current = (int)$m[1];

			// last index (PON port index)
			$idx = substr($oidWithIndex, strrpos($oidWithIndex, '.') + 1);
			if ($idx === false || $idx === '') continue;

			// want to disable -> value must be 2
			if ($current !== 2) {
				@snmp2_set(
					$host,
					$this->writeCommunity,
					$baseOid . '.' . $idx,
					'i',
					2, // disabled
					$this->snmptimeout,
					$this->retry
				);
				$changed[] = $idx;
			}
		}

		return ['status' => 'ok', 'changed' => $changed];
	}

    protected function readUplink()
    {
        return (new OltFacade($this->model, $this->model))
            ->readUplink($this->model);
    }

    public function configureUplink()
    {
        $uplinkport = $this->data['uplinkport'] ?? null;
        $vlan = $this->data['vlan'] ?? null;
        $ifalias = $this->data['ifalias'] ?? null;
        $theindex = $this->data['theindex'] ?? null;

        if (! empty($vlan)) {
            abort_if(empty($uplinkport), 422, 'Uplink port is required when configuring a VLAN.');
            preg_match('/([0-9]){1,3}\/([0-9]{1,3})\/([0-9]){1,3}/', $uplinkport, $result);
            abort_if(count($result) < 4, 422, 'Uplink port format is invalid. Expected format: X/X/X');

            [,$frame, $board, $port] = $result;
            $host = $this->host.":".$this->snmpport;

            $huawei = new OltFacade($this->model, $this->model);

            $huawei->configureUplink($vlan, $frame, $board, $port);
        }

        if (! empty($ifalias)) {
            $host = $this->host.":".$this->snmpport;
            @snmp2_set($host, $this->writeCommunity, $this->oid['ifalias'].".".$theindex, 's', $ifalias);
        }
    }

    public function undoUplinkConfiguration()
    {
        $uplinkport = $this->data['uplinkport'] ?? null;
        $vlan = $this->data['vlan'] ?? null;

        abort_if(empty($vlan), 422, 'Vlan cannot be empty.');
        abort_if(empty($uplinkport), 422, 'uplinkport cannot be empty.');

        preg_match('/([0-9]){1,3}\/([0-9]{1,3})\/([0-9]){1,3}/', $uplinkport, $result);

        [,$frame, $board, $port] = array_pad($result, 2, null);
        $huawei = new OltFacade($this->model, $this->model);

        $huawei->undoUplink($vlan, $frame, $board, $port);
        return ['success' => true];
    }

    protected function checkExistOnu()
    {
        $host = $this->host.":".$this->snmpport;
        $data = [];
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        $result = snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3", $this->snmptimeout, $this->retry);

        $bulkWrite = [];
        //$result = $this->clearSNMPResult($result);
        $olt_ip = $this->model->olt_ip;
        $olt_model = $this->model->model;
        $olt_name = $this->model->name;
        foreach ($result as $key => $value) {

            $interfaceindex = $this->arrayLastElement($key,2);
            $onuindex = $this->arrayLastElement($key,1);
            $sn = (string) normalizeSnmp($value);
            $rawsn = snToRawSN($sn);

            // we need to save the below data to the database
            // we need to find all data within one interface / board / port and reset/remove the link of this data wwhich do not match.
            // reset olt, interfaceindex, onuindex, shelf, board, port for onus not in the below list.
            $shelf_no = ( $interfaceindex & bindec('00000001111110000000000000000000') ) >> 19 ;
            $board = ( $interfaceindex & bindec('00000000000001111110000000000000') ) >> 13 ;
            $port = ( $interfaceindex & bindec('00000000000000000001111100000000') ) >> 8;

            $bulkWrite[] = ['updateOne'  => [
                ['sn' => $sn],
                [
                    '$set' => ['interfaceindex' => $interfaceindex, 'onuindex' => $onuindex],
                    '$setOnInsert' => [
                        'sn' => $sn,
                        'rawsn' => $rawsn,
                        'created_by' => 'system',
                        'created_at' => new UTCDateTime
                    ],
                ],
                ['upsert' => true]
            ]];
            $data[] = [
                    'interfaceindex' => $interfaceindex,
                    'onuindex' => $onuindex,
                    'sn' => (string)$sn,
                    'rawsn' => (string)$rawsn,
                ];

          }
        try {
            mongoCollection('internet/onu')->bulkWrite($bulkWrite);
        } catch (\Throwable $e) {
            report($e);
        }

        return $data;
    }

    protected function checkNewOnu()
    {
        // If this OLT is ZTE, use the ZTE reader and return immediately
		$vendorHint = strtolower((string)($this->model->vendor ?? $this->model->model ?? $this->model->name ?? ''));
		if (strpos($vendorHint, 'zte') !== false) {
			return $this->checkNewOnuZte();   // <— ZTE path (added)
		}

        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        $host = $this->host.":".$this->snmpport;
        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        try {
            $result = snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.21.1.10", $this->snmptimeout, $this->retry);
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        $result = $this->clearSNMPResult($result);

        $olt_ip = $this->model->olt_ip;
        $olt_model = $this->model->model;
        $olt_name = $this->model->name;

        foreach ($result as $key => $value) {
            $theindex = $this->arrayLastElement($key);
             try {
                $type = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
            } catch (\Throwable $e) {
                continue;
            }
            $type = $this->clearSNMPResult($type);

            $shelf_no = ( $theindex & bindec('00000001111110000000000000000000') ) >> 19 ;
            $board = ( $theindex & bindec('00000000000001111110000000000000') ) >> 13 ;
            $port = ( $theindex & bindec('00000000000000000001111100000000') ) >> 8;

            $type = Str::before($type, " ");

            $description = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
            $description = clearSNMPResult($description);

            $alias = @snmp2_get($host, $this->readCommunity, $this->oid['ifalias'].".".$theindex, $this->snmptimeout, $this->retry);
            $alias = clearSNMPResult($alias);

            $onu_qty_in_interface = @snmp2_get($host, $this->readCommunity, $this->oid['ONU_QTY_IN_INTERFACE'].".".$theindex, $this->snmptimeout, $this->retry);
            $onu_qty_in_interface = clearSNMPResult($onu_qty_in_interface);

            $onu_data = null;
            $total_onus_found = 0;
            for($i=0; $i <= $onu_qty_in_interface; $i++) {
                $snmp_sn = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.".$theindex.".".$i, $this->snmptimeout, $this->retry);

                if($snmp_sn == false) continue;
                $total_onus_found++;
                $onuindex = $i;
                $sn = (string) normalizeSnmp($snmp_sn);
                $rawsn = snToRawSN($sn);

                $others = model('internet/onu')
                ->caseInsensitive()
                ->where('sn', '!=', $sn)
                ->where('interfaceindex', $theindex)
                ->where('onuindex', $onuindex)
                ->where('olt.value', $this->model->id)
                ->get();

                foreach ($others as $item) {
                    $item->fill(['onuindex' => null])->saveRelations();
                    if (empty($item->customer)) $item->delete();
                }

                $this->dispatch('ManageOlt', [
                    'model' => $this->model->id,
                    'data' => ['interfaceindex' => $theindex, 'onuindex' => $onuindex],
                    'action' => 'importOnu'
                ]);

                $onu_data[] = [
					'interfaceindex' => $theindex,
					'onuindex'       => $onuindex,
					'sn'             => (string)$sn,
					'rawsn'          => (string)$rawsn,
				];
            }

			$data[] = [
				"olt_name"                 => $olt_name,
				"olt_model"                => $olt_model,
				"olt_ip"                   => $olt_ip,
				"description"              => $description,
				"alias"                    => $alias,
				"type"                     => $type,
				"index"                    => $theindex,
				"shelf_no"                 => $shelf_no,
				"board"                    => $board,
				"port"                     => $port,
				"onu_qty_in_interface"     => $onu_qty_in_interface,
				"ont_registered_in_interface" => $onu_data,
				"updated_at"               => (string)now()
			];
        }

        return $data;
    }

    // ZTE reader: auto-discovers ONUs from ZTE table and mirrors Huawei structure
    /**
    * ZTE variant i checkNewOnu – kthen të njëjtin format si Huawei.
    */
    protected function checkNewOnuZte()
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $host = (strpos($this->host, ':') !== false)
            ? $this->host
            : ($this->host . ':' . ($this->snmpport ?? 161));

        $data = [];

        try {
            $result = snmp2_real_walk(
                $host,
                $this->readCommunity,
                $this->oid['pondescription'],
                $this->snmptimeout,
                $this->retry
            );
        } catch (\Throwable $e) {
            abort(422, "Could not connect to OLT, please check the given IP and Credentials!");
        }

        if ($result === false || empty($result)) {
            return [];
        }

        $result   = $this->clearSNMPResult($result);

        $olt_ip    = $this->model->olt_ip;
        $olt_model = $this->model->model;
        $olt_name  = $this->model->name;

        foreach ($result as $key => $value) {
            $theindex = $this->arrayLastElement($key);
            if (!is_numeric($theindex)) {
                continue;
            }
            $theindex = (int)$theindex;

            // ---------------- TYPE + DESCRIPTION ----------------
            $description = (string)$value;              // p.sh. "GPON 0/1/0" ose "xPON 0/1/0"
            $rawType    = Str::before($description, " ");
            $rawLow     = strtolower($rawType);

            // ✅ Normalize: vetëm GPON ose XPON
            if (str_contains($rawLow, 'gpon')) {
                $type = 'GPON';
            } elseif (str_contains($rawLow, 'xpon')) {
                $type = 'XPON';
            } else {
                // fallback – mos prish API-n nëse del diçka tjetër
                $type = strtoupper($rawType);
            }

            // alias
            $alias = @snmp2_get(
                $host,
                $this->readCommunity,
                $this->oid['ifalias'] . "." . $theindex,
                $this->snmptimeout,
                $this->retry
            );
            $alias = clearSNMPResult($alias);

            // ---- ONUs në këtë PON (independent) ----
            $onuWalkOid = ".1.3.6.1.4.1.3902.1082.500.20.2.1.2.1.3.$theindex";

            $onu_entries = @snmp2_real_walk(
                $host,
                $this->readCommunity,
                $onuWalkOid,
                $this->snmptimeout,
                $this->retry
            );

            $onu_data = null;
            $onu_qty_in_interface = 0;

            if ($onu_entries !== false && is_array($onu_entries) && count($onu_entries) > 0) {
                $onu_data = [];

                foreach ($onu_entries as $onuKey => $rawValue) {
                    $rawStr = (string)$rawValue;

                    if (stripos($rawStr, "Hex-STRING") === false) {
                        continue;
                    }

                    $onuindex = $this->arrayLastElement($onuKey);
                    if (!is_numeric($onuindex)) {
                        continue;
                    }
                    $onuindex = (int)$onuindex;

                    $sn = (string) normalizeSnmp($rawValue);
                    if ($sn === '') {
                        continue;
                    }
                    $rawsn = snToRawSN($sn);

                    $onu_qty_in_interface++;

                    $others = model('internet/onu')
                        ->caseInsensitive()
                        ->where('sn', '!=', $sn)
                        ->where('interfaceindex', $theindex)
                        ->where('onuindex', $onuindex)
                        ->where('olt.value', $this->model->id)
                        ->get();

                    foreach ($others as $item) {
                        $item->fill(['onuindex' => null])->saveRelations();
                        if (empty($item->customer)) {
                            $item->delete();
                        }
                    }

                    $this->dispatch('ManageOlt', [
                        'model' => $this->model->id,
                        'data'  => [
                            'interfaceindex' => $theindex,
                            'onuindex'       => $onuindex,
                        ],
                        'action' => 'importOnu',
                    ]);

                    $onu_data[] = [
                        'interfaceindex' => $theindex,
                        'onuindex'       => $onuindex,
                        'sn'             => (string)$sn,
                        'rawsn'          => (string)$rawsn,
                    ];
                }

                if (empty($onu_data)) {
                    $onu_data = null;
                    $onu_qty_in_interface = 0;
                }
            }

            // Bitmask si te Huawei
            $shelf_no = ($theindex & bindec('00000001111110000000000000000000')) >> 19;
            $board    = ($theindex & bindec('00000000000001111110000000000000')) >> 13;
            $port     = ($theindex & bindec('00000000000000000001111100000000')) >> 8;

            $data[] = [
                "olt_name"                    => $olt_name,
                "olt_model"                   => $olt_model,
                "olt_ip"                      => $olt_ip,
                "description"                 => $description,
                "alias"                       => $alias,
                "type"                        => $type,                 // ✅ tash vetëm GPON/XPON
                "index"                       => (string)$theindex,
                "shelf_no"                    => $shelf_no,
                "board"                       => $board,
                "port"                        => $port,
                "onu_qty_in_interface"        => (string)$onu_qty_in_interface,
                "ont_registered_in_interface" => $onu_data,
                "updated_at"                  => (string)now(),
            ];
        }

        return $data;
    }

    // simple helpers (local to this class)
	private function parseZteIfNameForPos(string $name): array
	{
		if (preg_match('/(\d+)\/(\d+)\/(\d+)/', $name, $m)) {
			return [(int)$m[1], (int)$m[2], (int)$m[3]];
		}
		return [null, null, null];
	}

	private function guessZtePonType(string $descr): string
	{
		$d = strtolower($descr);
		if (str_contains($d, 'xgspon') || str_contains($d, 'xgpon')) return 'xgpon';
		if (str_contains($d, 'gpon'))  return 'gpon';
		if (str_contains($d, 'epon'))  return 'epon';
		return 'pon';
	}


    protected function checkPonPort()
    {   $theindex = "4194312192"; // needs to be added as parameter
    $host = $this->host.":".$this->snmpport;

    $data = [];

    snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

    $olt_ip = $this->model->olt_ip;
    $olt_model = $this->model->model;
    $olt_name = $this->model->name;

    $type = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
    $type = $this->clearSNMPResult($type);

    $shelf_no = ( $theindex & bindec('00000001111110000000000000000000') ) >> 19 ;
    $board = ( $theindex & bindec('00000000000001111110000000000000') ) >> 13 ;
    $port = ( $theindex & bindec('00000000000000000001111100000000') ) >> 8;

    $type = Str::before($type, " ");

    $description = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
    $description = clearSNMPResult($description);

    $alias = @snmp2_get($host, $this->readCommunity, $this->oid['ifalias'].".".$theindex, $this->snmptimeout, $this->retry);
    $alias = clearSNMPResult($alias);

    $adminstatus = @snmp2_get($host, $this->readCommunity, $this->oid['adminstatus'].".".$theindex, $this->snmptimeout, $this->retry);
    $adminstatus = clearSNMPResult($adminstatus);

    $ponstatus = @snmp2_get($host, $this->readCommunity, $this->oid['ponstatus'].".".$theindex, $this->snmptimeout, $this->retry);
    $ponstatus = clearSNMPResult($ponstatus);

    $rangemin = @snmp2_get($host, $this->readCommunity, $this->oid['rangemin'].".".$theindex, $this->snmptimeout, $this->retry);
    $rangemin = clearSNMPResult($rangemin);

    $rangemax = @snmp2_get($host, $this->readCommunity, $this->oid['rangemax'].".".$theindex, $this->snmptimeout, $this->retry);
    $rangemax = clearSNMPResult($rangemax);

    $txpower = @snmp2_get($host, $this->readCommunity, $this->oid['txpower'].".".$theindex, $this->snmptimeout, $this->retry);
    $txpower = clearSNMPResult($txpower);

    $onu_qty_in_interface = @snmp2_get($host, $this->readCommunity, $this->oid['ONU_QTY_IN_INTERFACE'].".".$theindex, $this->snmptimeout, $this->retry);
    $onu_qty_in_interface = clearSNMPResult($onu_qty_in_interface);
    snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
    $ont_registered_in_interface = @snmp2_real_walk($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.".$theindex, $this->snmptimeout, $this->retry);

    $vlans = [];
     // old
    // $raw_vlan = @snmp2_real_walk($host, $this->readCommunity,"1.3.6.1.4.1.2011.5.6.1.1.1.2", $this->snmptimeout, $this->retry);
    $raw_vlan = @snmp2_real_walk($host, $this->readCommunity,"1.3.6.1.2.1.17.7.1.4.3.1", $this->snmptimeout, $this->retry);
    if (is_array($raw_vlan)) {
        foreach ($raw_vlan as $key => $value) {
            $vlans[] = arrayLastElement($key);
        }
    }

    $onu_data = null;
    if($ont_registered_in_interface!=false)
    {
        foreach ( $ont_registered_in_interface as $key => $value)
        {
            $onuindex = arrayLastElement($key);

            $sn = normalizeSnmp($value);

            $rawsn = snToRawSN($sn);

            $ont_status = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_status = clearSNMPResult($ont_status);

            $ont_description = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            if (Str::of($ont_description)->startsWith('Hex-STRING:')) {
                $ont_description = $this->hexToString(clearSNMPResult($ont_description));
            } else {
                $ont_description = clearSNMPResult($ont_description);
            }

            $ont_distance = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.20.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_distance = clearSNMPResult($ont_distance);

            $ont_down_cause = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_down_cause = clearSNMPResult($ont_down_cause);

            $ont_type = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.8.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_type = clearSNMPResult($ont_type);

            $ont_profile = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.43.1.7.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_profile = clearSNMPResult($ont_profile);

            $ont_main_vlan = @snmp2_real_walk($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.49.1.8.". $theindex.".". $onuindex, $this->snmptimeout, $this->retry);
            $ont_vlans = null;
            if($ont_main_vlan!=false)
            {
                foreach($ont_main_vlan as $key => $value)
                        {     //$vlan_index = arrayLastElement($key);

                          $ont_vlans[] = [
                               //'vlan_index' => $vlan_index,
                             'vlan_id' => clearSNMPResult($value)
                         ];
                     }
                 }

                 $ont_raw_ethernet_vlans = @snmp2_real_walk($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.7.". $theindex.".". $onuindex, $this->snmptimeout, $this->retry);
                 $ont_ethernet_vlans = null;
                 if($ont_raw_ethernet_vlans!=false)
                 {
                    foreach($ont_raw_ethernet_vlans as $key => $value)
                        {     $ethernet_index = arrayLastElement($key);
                          $ethernetOperateStatus = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.62.1.5.". $theindex.".". $onuindex.".".$ethernet_index, $this->snmptimeout, $this->retry);
                          $ont_ethernet_vlans[] = [
                             'ethernet_index' => $ethernet_index,
                             'vlan_id' => clearSNMPResult($value),
                             'ethernetOperateStatus' => clearSNMPResult($ethernetOperateStatus)
                         ];
                     }
                 }

                $service_ports=null;
                foreach ($vlans as $value) {
                    // old
                    // $service_port = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.5.14.5.5.1.7.".$theindex.".4.".$onuindex.".4294967295.4294967295.1.".(int)$value, $this->snmptimeout, $this->retry);
                    $service_port = @snmp2_get($host, $this->readCommunity,"1.3.6.1.2.1.17.7.1.4.3.1.".$theindex.".4.".$onuindex.".4294967295.4294967295.1.".(int)$value, $this->snmptimeout, $this->retry);

                    $service_port = clearSNMPResult($service_port);

                    if($service_port=="-1" || $service_port==false) continue;

                    $service_port_download = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.5.14.5.2.1.21.".$service_port, $this->snmptimeout, $this->retry);
                    $service_port_download = clearSNMPResult($service_port_download);

                    $service_port_upload = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.5.14.5.2.1.22.".$service_port, $this->snmptimeout, $this->retry);
                    $service_port_upload = clearSNMPResult($service_port_upload);

                    $service_port = (int)$service_port - 1;


                    $service_ports[] = [
                        'vlan' => $value,
                        'service_port' => $service_port,
                        'service_port_download' => $service_port_download,
                        'service_port_upload' => $service_port_upload
                    ];
                }

                    //$ont_temperature = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
                    //$ont_temperature = clearSNMPResult($ont_temperature);

                    //$rxOltSignal = @snmp2_get($host, $this->readCommunity,"1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
                    //$rxOltSignal = clearSNMPResult($rxOltSignal);
                    //$rxOltSignal = ((int)$rxOltSignal - 10000) / 100;

                $onu_data[] = [
                    'interfaceindex' => $theindex,
                    'onuindex' => $onuindex,
                    'sn' => (string)$sn,
                    'rawsn' => (string)$rawsn,
                    'ont_description' => $ont_description,
                    'ont_type' => $ont_type,
                    'ont_profile' => $ont_profile,
                    'ont_vlans' => $ont_vlans,
                    'service_ports' => $service_ports,
                    'ont_ethernet_vlans' => $ont_ethernet_vlans,
                        //'rxOltSignal' => $rxOltSignal,
                        //'ont_temperature' => $ont_temperature,
                    'ont_distance' => $ont_distance,
                    'ont_status' => $ont_status,
                    'ont_down_cause' => (int)$ont_down_cause
                ];
                    //dd($onu_data);
            }
        }

        $ponuptime = @snmp2_get($host, $this->readCommunity, $this->oid['ponuptime'].".".$theindex, $this->snmptimeout, $this->retry);
        $ponuptime = clearSNMPResult($ponuptime);
        $ponuptime = Str::between($ponuptime, "(", ")");
        $ponuptime = readableSeconds(substr($ponuptime, 0, -2));

        $data[] = [
            "olt_name" =>$olt_name,
            "olt_model" =>$olt_model,
            "olt_ip" =>$olt_ip,
            "description" => $description,
            "alias" => $alias,
            "type" => $type,
            "index" =>$theindex,
            "shelf_no" => $shelf_no,
            "board" => $board,
            "port" => $port,
            "ponuptime" => $ponuptime,
            "rangemin" => $rangemin,
            "rangemax" => $rangemax,
            "adminstatus" => $adminstatus,
            "status" => $ponstatus,
            "txpower" => $txpower,
            "onu_qty_in_interface" => $onu_qty_in_interface,
            "ont_registered_in_interface" => $onu_data,
            "updated_at" => (string)now()
        ];
            //dd($data);


    /*    $this->model->fill([
            'content.pon' => $data
        ])->saveRelations();
*/
        return $data;
    }


    protected function importOnu()
    {
        // Vendor hint prej modelit (olt)
        $vendorHint = strtolower((string)($this->model->vendor ?? $this->model->model ?? $this->model->name ?? ''));
        // Nëse është ZTE -> shko në logjikën e re ZTE
        /* if (strpos($vendorHint, 'zte') !== false) {
            return $this->importOnuZte();
        } */

        if (strpos($vendorHint, 'zte') !== false) {
            return []; // skip for ZTE
        }

        $this->validate([
            'interfaceindex' => 'required|numeric',
            'onuindex' => 'required|numeric',
        ]);

        $theindex = $this->data["interfaceindex"];
        $onuindex = $this->data["onuindex"];
        $host = $this->host.":".$this->snmpport;
        $data = [];

        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);

        $olt_ip = $this->model->olt_ip;
        $olt_model = $this->model->model;
        $olt_name = $this->model->name;

        $card_type = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
        $card_type = $this->clearSNMPResult($card_type);

        $shelf_no = ($theindex & bindec('00000001111110000000000000000000')) >> 19 ;
        $board = ($theindex & bindec('00000000000001111110000000000000')) >> 13 ;
        $port = ($theindex & bindec('00000000000000000001111100000000')) >> 8;

        $card_type = Str::before($card_type, " ");

        $description = @snmp2_get($host, $this->readCommunity, $this->oid['pondescription'].".".$theindex, $this->snmptimeout, $this->retry);
        $description = clearSNMPResult($description);

        $alias = @snmp2_get($host, $this->readCommunity, $this->oid['ifalias'].".".$theindex, $this->snmptimeout, $this->retry);
        $alias = clearSNMPResult($alias);

        $txpower = @snmp2_get($host, $this->readCommunity, $this->oid['txpower'].".".$theindex, $this->snmptimeout, $this->retry);
        $txpower = clearSNMPResult($txpower);

        $onu_qty_in_interface = @snmp2_get($host, $this->readCommunity, $this->oid['ONU_QTY_IN_INTERFACE'].".".$theindex, $this->snmptimeout, $this->retry);
        $onu_qty_in_interface = clearSNMPResult($onu_qty_in_interface);
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        $ont_registered_in_interface = @snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry) ?: [];

        $vlans = [];
        $raw_vlan = @snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.5.6.1.1.1.2", $this->snmptimeout, $this->retry);
        if (is_array($raw_vlan)) {
            foreach ($raw_vlan as $key => $value) {
                $vlans[] = arrayLastElement($key);
            }
        }

        $onu_data = null;
        foreach ($ont_registered_in_interface as $key => $value) {
            $onuindex = arrayLastElement($key);
            $sn = normalizeSnmp($value);

            $rawsn = snToRawSN($sn);


            $ont_status = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.15.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_status = clearSNMPResult($ont_status);

            $ont_description = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_description = clearSNMPResult($ont_description);

            $ont_distance = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.20.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_distance = clearSNMPResult($ont_distance);

            $lastdowncause = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $lastdowncause = clearSNMPResult($lastdowncause);

            $ont_type = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.8.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_type = clearSNMPResult($ont_type);

            $ont_profile = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.43.1.7.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $ont_profile = clearSNMPResult($ont_profile);

            $ont_main_vlan = @snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.49.1.8.". $theindex.".". $onuindex, $this->snmptimeout, $this->retry);
            $ont_vlans = null;
            if ($ont_main_vlan != false) {
                foreach ($ont_main_vlan as $key => $value) {   //$vlan_index = arrayLastElement($key);
                    $ont_vlans[] = [
                    //'vlan_index' => $vlan_index,
                        'vlan_id' => clearSNMPResult($value)
                    ];
                }
            }

            $ont_raw_ethernet_vlans = @snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.7.". $theindex.".". $onuindex, $this->snmptimeout, $this->retry);
            $ont_ethernet_vlans = null;
            //$configured_as = 'Router';
            $mode = 'lan';
            $allowedVlans = null;
            if ($ont_raw_ethernet_vlans != false) {
                foreach ($ont_raw_ethernet_vlans as $key => $value) {
                    $vlan_id = clearSNMPResult($value);
                    if ($vlan_id != 1) {
                        //$configured_as = 'Bridge';
                    }
                    $ethernet_index = arrayLastElement($key);
                    $ethernetOperateStatus = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.62.1.5.". $theindex.".". $onuindex.".".$ethernet_index, $this->snmptimeout, $this->retry);
                    if ($vlan_id == "1") $mode = 'lan';
                    if ($vlan_id != "1") $mode = 'access';

                    @$raw_vlans = @snmp2_real_walk($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.147.1.7.". $theindex.".". $onuindex.".47.".$ethernet_index); // hwGponDeviceOntPortVlanSVlan
                    if ($raw_vlans != false) {
                        if ($vlan_id == "1") $mode = "trunk";
                        if ($vlan_id != "1") $mode = "hybrid";

                        foreach ($raw_vlans as $key => $value) {
                            $allowedVlans[] = clearSNMPResult($value);
                        }
                    }

                    $ont_ethernet_vlans[] = [
                        'index' => $ethernet_index,
                        'vlan_id' => $vlan_id,
                        'status' => clearSNMPResult($ethernetOperateStatus),
                        'mode' => $mode,
                        'allowedVlans' => $allowedVlans
                    ];
                }
            }

            $service_ports = null;
            foreach ($vlans as $value) {
                @$service_port = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.5.14.5.5.1.7.".$theindex.".4.".$onuindex.".4294967295.4294967295.1.".(int)$value, $this->snmptimeout, $this->retry);
                $service_port = clearSNMPResult($service_port);

                if ($service_port == "-1" || $service_port == false) continue;

                @$service_port_download = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.5.14.5.2.1.21.".$service_port, $this->snmptimeout, $this->retry);
                $service_port_download = clearSNMPResult($service_port_download);

                @$service_port_upload = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.5.14.5.2.1.22.".$service_port, $this->snmptimeout, $this->retry);
                $service_port_upload = clearSNMPResult($service_port_upload);

                $service_port = (int)$service_port - 1;

                $vlan = collect($this->model->configurations['vlan'] ?? [])->firstWhere('index', (string) $value) ?? [];
                $type = 'data';
                if (($vlan['default_for_iptv'] ?? false) == true || ($vlan['used_for_iptv'] ?? false) == true) {
                    $type = 'iptv';
                }
                if (($vlan['default_for_voip'] ?? false) == true || ($vlan['used_for_voip'] ?? false) == true) {
                    $type = 'voip';
                }
                if (($vlan['default_for_mgmt'] ?? false) == true || ($vlan['used_for_mgmt'] ?? false) == true) {
                    $type = 'mng';
                }
                if (($vlan['default_vlan'] ?? false)) {
                    $type = 'data';
                }
                $service_ports[] = [
                    'vlan' => $value,
                    'service_type' => $type,
                    'service_port' => $service_port,
                    'service_port_download' => $service_port_download,
                    'service_port_upload' => $service_port_upload
                ];
            }


            $ont_temperature = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);

            $ont_temperature = clearSNMPResult($ont_temperature);

            $rxoltsignal = @snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.6.".$theindex.".".$onuindex, $this->snmptimeout, $this->retry);
            $rxoltsignal = clearSNMPResult($rxoltsignal);
            // $rxOltSignal = ((int)$rxOltSignal - 10000) / 100;

            $rxontsignal = clearSNMPResult(snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4.".$theindex."."."$onuindex"));
            // $rxontSignal = (int)$rxontsignal / 100;

            $cattv = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.47.1.9.".$theindex."."."$onuindex"));

            $cattvpower = clearSNMPResult(@snmp2_get($host, $this->readCommunity, "1.3.6.1.4.1.2011.6.128.1.1.2.51.1.7.".$theindex."."."$onuindex"));

            $onu = "OLT - " . $olt_model . " " . $description;
            // $catTVPower = (int)$catTVPower / 100;

            $onu_data[] = [
                'interfaceindex' => $theindex,
                'onuindex' => $onuindex,
                'sn' => (string)$sn,
                'rawsn' => (string)$rawsn,
                'tags' => ['onu'],
                'ont_description' => $ont_description,
                'onu' => $onu,
                'type' => $ont_type,
                'ont_profile' => $ont_profile,
                'ont_vlans' => $ont_vlans,
                'service_ports' => $service_ports,
                'ont_ethernet_vlans' => $ont_ethernet_vlans,
                'rxoltsignal' => $rxoltsignal,
                'rxontsignal' => $rxontsignal,
                'cattv' => $cattv,
                'cattvpower' => $cattvpower != "2147483647" ? $cattvpower : null,
                'ont_temperature' => $ont_temperature,
                'ont_distance' => $ont_distance,
                //'configured_as' => $configured_as,
                'status' => (int) $ont_status,
                'lastdowncause' => (int)$lastdowncause
            ];
        }

        foreach ((array) $onu_data as $onuData) {
            $onu = AppModel::collection('internet/onu')->withoutGlobalScope(\App\TeamScope::class)->caseInsensitive()->firstOrNew([
                'sn' => $onuData['sn']
            ], [
                'name' => $onuData['sn'],
                'sn' => $onuData['sn'],
                'rawsn' => $onuData['rawsn'],
            ]);
            $fill = $onuData;

            unset($fill['sn'], $fill['rawsn'], $fill['rxoltsignal'], $fill['rxontsignal'], $fill['catTVPower'], $fill['ont_ethernet_vlans']);
            $fill['olt_name'] = $olt_name;
            $fill['olt_model'] = $olt_model;
            $fill['tags'] = ['onu'];
            $fill['description'] = $description;
            $fill['alias'] = $alias;
            $fill['rawsn'] = $onuData['rawsn'];
            $fill['sn'] = $onuData['sn'];
            $fill['card_type'] = $card_type;
            $fill['shelf_no'] = $shelf_no;
            $fill['board'] = $board;
            $fill['port'] = $port;
            $fill['txpower'] = $txpower;
            $fill['rxoltsignal'] = $onuData['rxoltsignal'];
            $fill['rxontsignal'] = $onuData['rxontsignal'];
            $fill['cattvpower'] = $onuData['cattvpower'];
            $fill['ethernetportcount'] = (string)count((array) $onuData['ont_ethernet_vlans']);
            $fill['ethernetports'] = $onuData['ont_ethernet_vlans'];
            if (! $onu->exists || $onu->customer == null) {
                $idlist = [$onuData['sn'], $onuData['rawsn']];
                $deposit = model('logistics/deposits')
                ->where('created_at', '!=', null)
                ->whereIn('content.idlist', $idlist)
                ->caseInsensitive()->latest()
                ->first();
                $customer = $deposit ? $deposit->getLoadedRelation('customer', true) : null;
                $subscription = $deposit ? $deposit->getLoadedRelation('subscription', true) : null;
                if ($deposit && $customer && $subscription) {
                    $onu = $onu->fill([
                        'customer' => [
                            'from' => $customer->getCollectionName(),
                            'value' => $customer->id
                        ],
                        'subscription' => [
                            'from' => "billing/subscriptions",
                            'value' => $subscription->id
                        ],
                        'deposit' => [
                            'from' => "logistics/deposits",
                            'value' => $deposit->id
                        ],
                    ]);
                    $onu = $onu->setRawRelation($customer->getCollectionName(), $customer->id);
                    $onu = $onu->setRawRelation('billing.subscriptions', $subscription->id);
                    $onu = $onu->setRawRelation('logistics.deposits', $deposit->id);
                }
            }

            $onu->fill($fill)->fill([
                'olt' => [
                    'from' => 'backbone/olts',
                    'value' => $this->model->id,
                    'name' => $this->model->name
                ]
            ])
            ->setRawRelation('backbone.olts', $this->model->id)
            ->saveQuietly();
        }

        $data[] = [
            "olt_name" => $olt_name,
            "olt_model" => $olt_model,
            "olt_ip" => $olt_ip,
            "description" => $description,
            "alias" => $alias,
            "card_type" => $card_type,
            "index" => $theindex,
            "shelf_no" => $shelf_no,
            "board" => $board,
            "port" => $port,
            "txpower" => $txpower,
            "onu_qty_in_interface" => $onu_qty_in_interface,
            "ont_registered_in_interface" => $onu_data,
            "updated_at" => (string)now()
        ];
        //dump($data);

        return $data;
        //}
    }


protected function handleTelnetConnection($model, $service)
{
    $index;
    $serviceName;
    $downloadSpeed;
    $uploadSpeed;

    $telnet = new Telnet($model);

    $connection = $telnet->Connect();

    $telnet->DoCommand('enable', $connection);

    $telnet->DoCommand('scroll 512', $connection);

    $telnet->DoCommand('undo interactive', $connection);

    $telnet->DoCommand('config', $connection);

    $telnet->DoCommand('traffic table ip index '.$index.' name "'.$serviceName.'" cir '.$downloadSpeed.' cbs '.($downloadSpeed * 150).' pir '.$uploadSpeed.' pbs '.($uploadSpeed * 2).' color-mode color-blind priority 0 inner-priority 0 priority-policy local-setting', $connection);

    abort_if(Str::contains($connection, "Failure: The traffic table exists already"), 422, "This traffic table already exists in system!");

    $telnet->DoCommand('', $connection);

    $telnet->Disconnect();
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

protected function clearSNMPResult($val) {
    $words = [
        "/IpAddress: /i",
        "/GAUGE32: /i",
        "/INTEGER: /i",
        "/Hex-STRING: /i",
        "/STRING: /i",
        "/Counter32: /i",
        "/Counter64: /i",
        "/Timeticks: /i",
        "/ hertz/i",
        "/ dBmV/i",
        "/ TenthdB/i",
        "/ -dBc/i",
        "/ codewords/i",
        "/ ms/i",
        "/ timeouts/i",
        "/ resets/i",
        "/ attempts/i",
        "/ maps/i",
        "/ messages/i",
        "/ ticks/i",
        '/"/i'
    ];

    $val = preg_replace($words, "", $val);

    if($val == "true(1)" || $val == "up(1)") $val = 1;
    if($val == "false(2)" || $val == "down(2)") $val = 2;

    return $val;
}

public function confirmCard()
{
    $this->validate([
        'slot' => 'required|numeric|min:0',
    ]);

    $slot = (int) $this->data['slot'];
    $huawei = new OltFacade($this->model, $this->model);

    $huawei->confirmCard($slot);

    return $this->readOltCards();
}

protected function arrayLastElement($string, $c = 1)
{
    $e = explode(".", $string);
    return $e[count($e)-$c];
}

    public function processOltList()
    {
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);

        //$olts = model('backbone/olts')
        //    ->where('created_at', 'exists', true)
        //    ->noCounter()
        //    ->get();

        $results = [];

        $timeout = 200000000;
        $retry = 3;

        //foreach ($olts as $olt) {
            try {
                $host = $this->model->olt_ip . ":" . $this->model->snmp_port;
                $writeCommunity = $this->model->snmp_readwrite_community;

                $huawei = new OltFacade($this->model, $this->model);
                $huawei->createOltPolicyRouteProfile('albismartroute', '1', '15', '117');

                $result2 = snmp2_real_walk($host, $writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.13.1.7", $timeout, $retry);
                foreach ($result2 as $oid => $value) {
                    if ($value === "albismart") {
                        $new_value = "albismartroute";
                    snmp2_set($host, $writeCommunity, $oid, 's', $new_value, $timeout, $retry);
                    }
                }

                $huawei->createOltPolicyRouteProfile('albismart', '1', '15', '117');

                $result2 = snmp2_real_walk($host, $writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.13.1.7", $timeout, $retry);
                foreach ($result2 as $oid => $value) {
                if ($value === "albismartroute") {
                    $new_value = "albismart";
                    snmp2_set($host, $writeCommunity, $oid, 's', $new_value, $timeout, $retry);
                }
                $result3 = snmp2_real_walk($host, $writeCommunity, "1.3.6.1.4.1.2011.6.145.1.1.1.13.1.7", $timeout, $retry);

            }

            } catch (Exception $e) {
                $results[] = 'Error: ' . $e->getMessage();
            }
        //}

        return $result3;
    }
    protected function validate(array $rules)
    {
        return Validator::make($this->data, $rules)->validate();
    }

    protected function sanitizeTelnet($value)
    {
        abort_if(preg_match('/[\x00-\x1f\x7f]/', (string) $value), 422, "Invalid characters detected in input.");
        return (string) $value;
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
