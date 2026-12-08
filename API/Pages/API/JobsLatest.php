<?php
/*
 * Bacularis - Bacula web interface
 *
 * Copyright (C) 2021-2026 Marcin Haba
 *
 * The main author of Bacularis is Marcin Haba, with contributors, whose
 * full list can be found in the AUTHORS file.
 *
 * You may use this file and others of this release according to the
 * license defined in the LICENSE file, which includes the Affero General
 * Public License, v3.0 ("AGPLv3") and some additional permissions and
 * terms pursuant to its AGPLv3 Section 7.
 *
 * This notice must be preserved when any source code is
 * conveyed and/or propagated.
 */

use Bacularis\API\Modules\BaculumAPIServer;
use Bacularis\Common\Modules\Errors\JobError;

/**
 * Latest catalog jobs endpoint.
 *
 * @author Marcin Haba <marcin.haba@bacula.pl>
 * @category API
 */
class JobsLatest extends BaculumAPIServer
{
	/**
	 * Return the latest accessible execution for each job, client and FileSet.
	 *
	 * @return void
	 */
	public function get(): void
	{
		$misc = $this->getModule('misc');
		$job_types = array_keys($misc->job_types);
		$job_states = $misc->getJobState();
		$job_statuses = array_keys($job_states);
		$types = $this->getCodes('job_type', $job_types);
		$statuses = $this->getCodes('job_status', $job_statuses);
		if (is_null($types) || is_null($statuses)) {
			$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
			$this->error = JobError::ERROR_INVALID_COMMAND;
			return;
		}

		$bconsole = $this->getModule('bconsole');
		$result = $bconsole->bconsoleCommand(
			$this->director,
			['.jobs'],
			null,
			true
		);
		if ($result->exitcode !== 0) {
			$this->output = $result->output;
			$this->error = $result->exitcode;
			return;
		}
		if (!is_array($result->output)) {
			$this->output = JobError::MSG_ERROR_INTERNAL_ERROR;
			$this->error = JobError::ERROR_INTERNAL_ERROR;
			return;
		}
		if (count($result->output) === 0) {
			$this->output = [];
			$this->error = JobError::ERROR_NO_ERRORS;
			return;
		}

		$criteria = [
			'Job.Name' => [[
				'operator' => 'IN',
				'vals' => $result->output
			]]
		];
		if (count($types) > 0) {
			$criteria['Job.Type'] = [[
				'operator' => 'OR',
				'vals' => $types
			]];
		}
		if (count($statuses) > 0) {
			$criteria['Job.JobStatus'] = [[
				'operator' => 'OR',
				'vals' => $statuses
			]];
		}
		$job_manager = $this->getModule('job');
		$this->output = $job_manager->getLatestJobs($criteria);
		$this->error = JobError::ERROR_NO_ERRORS;
	}

	/**
	 * Validate a string of catalog job type or status codes.
	 *
	 * @param string $name query parameter name
	 * @param array $allowed allowed single-character codes
	 * @return null|array codes, or null if the parameter is invalid
	 */
	private function getCodes(string $name, array $allowed): ?array
	{
		if (!$this->Request->contains($name)) {
			return [];
		}
		$value = $this->Request[$name];
		if (!is_string($value) || $value === '') {
			return null;
		}
		$codes = str_split($value);
		foreach ($codes as $code) {
			if (!in_array($code, $allowed, true)) {
				return null;
			}
		}
		return array_values(array_unique($codes));
	}
}
