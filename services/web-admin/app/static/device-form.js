(() => {
  const form = document.querySelector('[data-device-form]');
  if (!form) return;

  const versionSelect = form.querySelector('[data-snmp-version]');
  const securityLevelSelect = form.querySelector('[data-snmpv3-security-level]');
  const monitoringSystemSelect = form.querySelector('[data-monitoring-system]');

  const setVisible = (selector, visible) => {
    form.querySelectorAll(selector).forEach((element) => {
      element.hidden = !visible;
      element.querySelectorAll('input, select').forEach((input) => {
        input.disabled = !visible;
      });
    });
  };

  const setRequired = (selector, required) => {
    form.querySelectorAll(selector).forEach((input) => {
      input.required = required;
    });
  };

  const updateMonitoringFields = () => {
    if (!monitoringSystemSelect) return;
    const ms = monitoringSystemSelect.value;
    const showZabbix = ms === 'zabbix' || ms === 'both';
    setVisible('[data-zabbix-section]', showZabbix);
  };

  if (monitoringSystemSelect) {
    monitoringSystemSelect.addEventListener('change', updateMonitoringFields);
    updateMonitoringFields();
  }

  const setVisible = (selector, visible) => {
    form.querySelectorAll(selector).forEach((element) => {
      element.hidden = !visible;
      element.querySelectorAll('input, select').forEach((input) => {
        input.disabled = !visible;
      });
    });
  };

  const setRequired = (selector, required) => {
    form.querySelectorAll(selector).forEach((input) => {
      input.required = required;
    });
  };

  const updateSnmpFields = () => {
    const version = versionSelect.value;
    const securityLevel = securityLevelSelect.value;
    const isV3 = version === '3';
    const needsAuth = isV3 && (securityLevel === 'authNoPriv' || securityLevel === 'authPriv');
    const needsPriv = isV3 && securityLevel === 'authPriv';

    setVisible('[data-snmp-v12]', !isV3);
    setVisible('[data-snmp-v3]', isV3);
    setVisible('[data-snmpv3-auth]', needsAuth);
    setVisible('[data-snmpv3-priv]', needsPriv);

    setRequired('[data-required-for="v12"]', !isV3);
    setRequired('[data-required-for="v3"]', isV3);
    setRequired('[data-required-for="v3-auth"]', needsAuth);
    setRequired('[data-required-for="v3-priv"]', needsPriv);
  };

  versionSelect.addEventListener('change', updateSnmpFields);
  securityLevelSelect.addEventListener('change', updateSnmpFields);
  updateSnmpFields();

  const templatePicker = form.querySelector('[data-template-picker]');
  if (templatePicker) {
    const target = templatePicker.querySelector('[data-template-target]');
    const search = templatePicker.querySelector('[data-template-search]');
    const options = templatePicker.querySelector('[data-template-options]');

    const syncTarget = () => {
      const selected = Array.from(options.selectedOptions).map((option) => option.value);
      target.value = selected.join(', ');
    };

    const applyFilter = () => {
      const needle = search.value.trim().toLowerCase();
      Array.from(options.options).forEach((option) => {
        option.hidden = needle.length > 0 && !option.textContent.toLowerCase().includes(needle);
      });
    };

    options.addEventListener('change', syncTarget);
    search.addEventListener('input', applyFilter);
    form.querySelectorAll('[data-template-add]').forEach((button) => {
      button.addEventListener('click', () => {
        const value = button.getAttribute('data-template-add');
        Array.from(options.options).forEach((option) => {
          if (option.value === value) option.selected = true;
        });
        const selected = new Set(target.value.split(',').map((item) => item.trim()).filter(Boolean));
        selected.add(value);
        target.value = Array.from(selected).join(', ');
      });
    });
    syncTarget();
  }
})();
