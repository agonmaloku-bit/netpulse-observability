<?php

namespace App\Protocols;

use App\AppModel;

class OltFacade
{

    public $onu;

    /**
     * @var \App\Protocols\HuaweiOLT|\App\Protocols\Ince|\App\Protocols\NokiaOLT|\App\Protocols\ZyxelOLT|null
     */
    public $oltclass;

    public $type;

    /**
     * @param \App\AppModel         $onu
     * @param \App\AppModel|null    $olt
     */
	public function __construct($onu, $olt = null)
	{
		abort_if(!$onu instanceof AppModel, 422, "ONU model is required and must be a valid AppModel.");
		$this->onu = $onu;

		$tags   = $this->getOnuTags();
		$vendor = is_string($onu->vendor) ? strtolower($onu->vendor) : null;

		// Load OLT relation if not passed
		$olt = $olt ?: $onu->getLoadedRelation('olt', true);

		// Auto-detect vendor from OLT if ONU vendor not set
		if (!$vendor && $olt) {
			$vendor = strtolower($olt->vendor ?? $olt->model ?? '');
		}

		// Validate OLT connection properties when OLT is provided
		if ($olt instanceof AppModel) {
			abort_if(empty($olt->olt_ip), 422, "OLT IP address is not configured.");
			abort_if(!isset($olt->snmp_port), 422, "OLT SNMP port is not configured.");
			abort_if(empty($olt->snmp_readwrite_community), 422, "OLT SNMP community is not configured.");
		}

		if (in_array('nokia', $tags) || $vendor === 'nokia') {
			abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");
			$this->oltclass = new NokiaOLT($olt->olt_ip . ':' . $olt->snmp_port, $olt->snmp_readwrite_community);
			$this->type = 'nokia';
		}
		elseif (in_array('vsol', $tags)) {
			$this->oltclass = new Ince();
			$this->type = 'vsol';
		}
		elseif (in_array('ubiquiti', $tags)) {
			$this->oltclass = Ubiquiti::getUbiquiti($onu->source);
			$this->type = 'ubiquiti';
		}
		elseif (in_array('zyxel', $tags) || $vendor === 'zyxel') {
			abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");
			$this->oltclass = new ZyxelOLT($olt->olt_ip . ':' . $olt->snmp_port, $olt->snmp_readwrite_community);
			$this->type = 'zyxel';
		}
		elseif (in_array('zte', $tags) || $vendor === 'zte') {
			abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");
			$this->oltclass = new Zte($olt->olt_ip . ':' . $olt->snmp_port, $olt->snmp_readwrite_community);
			$this->type = 'zte';
		}
		else {
			// Safe fallback: Huawei
			abort_if(empty($olt), 422, "This ONU is not related with a OLT Server!");
			$this->oltclass = new HuaweiOLT($olt->olt_ip . ':' . $olt->snmp_port, $olt->snmp_readwrite_community);
			$this->type = 'huawei';
		}

		/**
		* Context injection fix
		* Ensures every vendor class (Zte, HuaweiOLT, ZyxelOLT, etc.)
		* always has access to both $olt and $onu internally.
		* This prevents "OLT context not found" errors across all functions.
		*/
		if (property_exists($this->oltclass, 'olt')) {
			$this->oltclass->olt = $olt;
		}
		if (property_exists($this->oltclass, 'model')) {
			$this->oltclass->model = $onu;
		}
		if (property_exists($this->oltclass, 'onu')) {
			$this->oltclass->onu = $onu;
		}
	}

    public static function getCompatibility(AppModel $onu)
    {
        $tags = array_map('strtolower', (array)($onu->tags ?? []));
        if (empty($tags)) {
            $deposit = $onu->getLoadedRelation("deposit", true);
            $tags = array_map('strtolower', (array) ($deposit->content[0]['snapshot']['tags'] ?? []));
        }

        $vendor = is_string($onu->vendor) ? strtolower($onu->vendor) : null;

        if (in_array('nokia', $tags) || $vendor === 'nokia') {
            $class = NokiaOLT::class;
        }
        else if (in_array('vsol', $tags)) {
            $class = Ince::class;
        }

        else if (in_array('ubiquiti', $tags)) {
            $class = Ubiquiti::class;
        }

        else if (in_array('zyxel', $tags) || $vendor === 'zyxel') {
            $class = ZyxelOLT::class;
        }

        else if (in_array('zte', $tags) || $vendor === 'zte') {
            $class = Zte::class;
        }

        else {
            $class = HuaweiOLT::class;
        }

        $compatibility = $class::$compatibility ?? [];

        return [
            'editOntprofile' => $compatibility['editOntprofile'] ?? false,
            'snEditable' => $compatibility['snEditable'] ?? false,
            'configureEthPort' => $compatibility['configureEthPort'] ?? false,
            'addServicePort' => $compatibility['addServicePort'] ?? false,
            'removeServicePort' => $compatibility['removeServicePort'] ?? false,
            'changeMode' => $compatibility['changeMode'] ?? false,
            'addVoipPots' => $compatibility['addVoipPots'] ?? false,
            'cattv' => $compatibility['cattv'] ?? false,
            'readFromTerminal' => $compatibility['readFromTerminal'] ?? false,
            'enableDisableOnu' => $compatibility['enableDisableOnu'] ?? false,
            'unprovision' => $compatibility['unprovision'] ?? false,
            'provision' => $compatibility['provision'] ?? false,
            'resyncConfig' => $compatibility['resyncConfig'] ?? false,
            'importOnu' => $compatibility['importOnu'] ?? false,
            'rebootOnu' => $compatibility['rebootOnu'] ?? false,
        ];
    }

    /**
     * @param  string $method
     * @param  array $parameters
     *
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        if (method_exists($this->oltclass, $method)) {
            return $this->oltclass->{$method}(...$parameters);
        }

        throw new \BadMethodCallException(sprintf(
            'Call to undefined method %s::%s()', $this->oltclass::class, $method
        ));

    }

    /**
     * @return array
     */
    public function getOnuTags()
    {
        if ($this->onu->getCollectionName() == 'backbone/olts') return [];
        if (! $this->onu->tags) {
            $deposit = $this->onu->getLoadedRelation("deposit", true);
            abort_if(empty($deposit), 422, "Deposit not found!");
            $tags = array_map('strtolower', (array) ($deposit->content[0]['snapshot']['tags'] ?? []));
            $this->onu->fill(['tags' => $tags])->saveQuietly();
            return $tags;
        }

        return array_map('strtolower', (array)($this->onu->tags ?? []));
    }

    /**
     * @param  string $name
     *
     * @return mixed
     */
    public function __get(string $name)
    {
        return $this->oltclass->{$name} ?? null;
    }

    /**
     * @param  string $name
     * @param  mixed  $value
     */
    public function __set(string $name, $value)
    {
        $this->oltclass->{$name} = $value;
    }
}
