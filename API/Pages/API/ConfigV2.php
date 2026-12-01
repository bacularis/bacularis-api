<?php
/*
 * Bacularis - Bacula web interface
 *
 * Copyright (C) 2021-2026 Marcin Haba
 *
 * The main author of Bacularis is Marcin Haba, with contributors, whose
 * full list can be found in the AUTHORS file.
 *
 * Bacula(R) - The Network Backup Solution
 * Baculum   - Bacula web interface
 *
 * Copyright (C) 2013-2019 Kern Sibbald
 *
 * The main author of Baculum is Marcin Haba.
 * The original author of Bacula is Kern Sibbald, with contributions
 * from many others, a complete list can be found in the file AUTHORS.
 *
 * You may use this file and others of this release according to the
 * license defined in the LICENSE file, which includes the Affero General
 * Public License, v3.0 ("AGPLv3") and some additional permissions and
 * terms pursuant to its AGPLv3 Section 7.
 *
 * This notice must be preserved when any source code is
 * conveyed and/or propagated.
 *
 * Bacula(R) is a registered trademark of Kern Sibbald.
 */

use Bacularis\API\Modules\BaculumAPIServer;
use Bacularis\Common\Modules\Errors\BaculaConfigError;

/**
 * Config endpoint.
 *
 * @author Marcin Haba <marcin.haba@bacula.pl>
 * @category API
 */
class ConfigV2 extends BaculumAPIServer
{
	public function get()
	{
		$misc = $this->getModule('misc');
		$has_component_type = $this->Request->contains('component_type');
		$has_resource_type = $this->Request->contains('resource_type');
		$has_resource_name = $this->Request->contains('resource_name');
		$component_type = $has_component_type && $misc->isValidComponentType($this->Request['component_type']) ? $this->Request['component_type'] : null;
		$resource_type = $has_resource_type && $misc->isValidResourceType($component_type, $this->Request['resource_type']) ? $this->Request['resource_type'] : null;
		$resource_name = $has_resource_name && $misc->isValidName($this->Request['resource_name']) ? $this->Request['resource_name'] : null;
		if (($has_component_type && is_null($component_type)) || ($has_resource_type && is_null($resource_type)) || ($has_resource_name && is_null($resource_name))) {
			$this->output = BaculaConfigError::MSG_ERROR_INVALID_COMMAND;
			$this->error = BaculaConfigError::ERROR_INVALID_COMMAND;
			return;
		}
		$apply_jobdefs = $this->Request->contains('apply_jobdefs') && $misc->isValidBoolean($this->Request['apply_jobdefs']) ? (bool) $this->Request['apply_jobdefs'] : null;
		$opts = [];
		if ($apply_jobdefs) {
			$opts['apply_jobdefs'] = $apply_jobdefs;
		}

		// Check if user is allowed to read resource type
		$rtype = strtolower($resource_type);
		$perm_key = sprintf('%s_res_perm', $component_type);
		if (key_exists($perm_key, $this->auth)) {
			$auth = array_change_key_case($this->auth[$perm_key]);
			if (empty($rtype)) {
				$this->output = BaculaConfigError::MSG_ERROR_USER_NOT_ALLOWED_TO_READ_RESOURCE_CONFIG;
				$this->error = BaculaConfigError::ERROR_USER_NOT_ALLOWED_TO_READ_RESOURCE_CONFIG;
				return;
			} elseif (isset($auth[$rtype])) {
				if (!in_array($auth[$rtype], ['ro', 'rw'])) {
					$this->output = BaculaConfigError::MSG_ERROR_USER_NOT_ALLOWED_TO_READ_RESOURCE_CONFIG;
					$this->error = BaculaConfigError::ERROR_USER_NOT_ALLOWED_TO_READ_RESOURCE_CONFIG;
					return;
				}
			}
		}

		$config = $this->getModule('bacula_setting')->getConfig(
			$component_type,
			$resource_type,
			$resource_name,
			$opts
		);
		$this->output = $config['output'];
		$this->error = $config['exitcode'];
	}

	public function set($id, $params)
	{
		$config = (array) $params;
		if (key_exists('config', $config) && is_string($config['config'])) {
			$config = json_decode($config['config'], true);
		} else {
			$config = [];
		}
		if (!is_array($config)) {
			$this->output = BaculaConfigError::MSG_ERROR_CONFIG_VALIDATION_ERROR;
			$this->error = BaculaConfigError::ERROR_CONFIG_VALIDATION_ERROR;
			return;
		}
		$misc = $this->getModule('misc');
		$has_component_type = $this->Request->contains('component_type');
		$has_resource_type = $this->Request->contains('resource_type');
		$has_resource_name = $this->Request->contains('resource_name');
		$component_type = $has_component_type && $misc->isValidComponentType($this->Request['component_type']) ? $this->Request['component_type'] : null;
		$resource_type = $has_resource_type && $misc->isValidResourceType($component_type, $this->Request['resource_type']) ? $this->Request['resource_type'] : null;
		$resource_name = $has_resource_name && $misc->isValidName($this->Request['resource_name']) ? $this->Request['resource_name'] : null;
		if (is_null($component_type) || ($has_resource_type && is_null($resource_type)) || ($has_resource_name && is_null($resource_name))) {
			$this->output = BaculaConfigError::MSG_ERROR_INVALID_COMMAND;
			$this->error = BaculaConfigError::ERROR_INVALID_COMMAND;
			return;
		}
		if (!is_null($resource_type) && !is_null($resource_name)) {
			// For single resource action check the config name
			if (!key_exists('Name', $config) || !is_string($config['Name']) || !$misc->isValidName($config['Name'])) {
				$this->output = BaculaConfigError::MSG_ERROR_INVALID_COMMAND;
				$this->error = BaculaConfigError::ERROR_INVALID_COMMAND;
				return;
			}
		}

		// Check if user is allowed to write resource type
		$rtype = strtolower($resource_type);
		$perm_key = sprintf('%s_res_perm', $component_type);
		if (key_exists($perm_key, $this->auth)) {
			$auth = array_change_key_case($this->auth[$perm_key]);
			if (empty($rtype) || is_null($resource_name)) {
				$this->output = BaculaConfigError::MSG_ERROR_USER_NOT_ALLOWED_TO_WRITE_RESOURCE_CONFIG;
				$this->error = BaculaConfigError::ERROR_USER_NOT_ALLOWED_TO_WRITE_RESOURCE_CONFIG;
				return;
			} elseif (isset($auth[$rtype])) {
				if (!in_array($auth[$rtype], ['rw'])) {
					$this->output = BaculaConfigError::MSG_ERROR_USER_NOT_ALLOWED_TO_WRITE_RESOURCE_CONFIG;
					$this->error = BaculaConfigError::ERROR_USER_NOT_ALLOWED_TO_WRITE_RESOURCE_CONFIG;
					return;
				}
			}
		}
		if (!is_null($resource_type) && !is_null($resource_name)) {
			if ($config['Name'] !== $resource_name) {
				// Rename request.
				// Check if the destination resource already exists.
				$res = $this->getModule('bacula_setting')->getConfig(
					$component_type,
					$resource_type,
					$config['Name']
				);
				if ($res['exitcode'] === 0 && count($res['output']) > 0) {
					$this->output = BaculaConfigError::MSG_ERROR_CONFIG_ALREADY_EXISTS;
					$this->error = BaculaConfigError::ERROR_CONFIG_ALREADY_EXISTS;
					return;
				}
			}
		}

		$result = $this->getModule('bacula_setting')->setConfig(
			$config,
			$component_type,
			$resource_type,
			$resource_name
		);
		if ($result['save_result'] === true) {
			$this->output = BaculaConfigError::MSG_ERROR_NO_ERRORS;
			$this->error = BaculaConfigError::ERROR_NO_ERRORS;
		} elseif ($result['is_valid'] === false) {
			$this->output = BaculaConfigError::MSG_ERROR_CONFIG_VALIDATION_ERROR . print_r($result['result'], true);
			$this->error = BaculaConfigError::ERROR_CONFIG_VALIDATION_ERROR;
		} else {
			$this->output = BaculaConfigError::MSG_ERROR_WRITE_TO_CONFIG_ERROR . print_r($result['result'], true);
			$this->error = BaculaConfigError::ERROR_WRITE_TO_CONFIG_ERROR;
		}
	}
}
