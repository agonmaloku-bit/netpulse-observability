# Web Admin

Operator web management platform for onboarding monitored devices into Zabbix and linking operators to Grafana and Zabbix dashboards.

The service collects SNMP connection data required by Zabbix, creates host groups and hosts through the Zabbix API, attaches selected templates, and stores a non-secret onboarding audit row in ClickHouse.

Secrets such as SNMP communities, SNMPv3 auth passphrases, and privacy passphrases are sent to Zabbix only. They are not written to ClickHouse.
