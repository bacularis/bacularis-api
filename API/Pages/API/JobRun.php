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
use Bacularis\Common\Modules\Errors\JobError;

/**
 * Job run endpoint.
 *
 * @author Marcin Haba <marcin.haba@bacula.pl>
 * @category API
 */
class JobRun extends BaculumAPIServer
{
	public function create($params)
	{
		$misc = $this->getModule('misc');
		$job = null;
		if (property_exists($params, 'id')) {
			$jobid = (int) ($params->id);
			$job_row = $this->getModule('job')->getJobById($jobid);
			$job = is_object($job_row) ? $job_row->name : null;
		} elseif (property_exists($params, 'name') && $misc->isValidName($params->name)) {
			$job = $params->name;
		}
		$level = null;
		if (property_exists($params, 'level')) {
			$level = $params->level;
		}
		$fileset = null;
		if (property_exists($params, 'filesetid')) {
			$filesetid = (int) ($params->filesetid);
			$fileset_row = $this->getModule('fileset')->getFileSetById($filesetid);
			$fileset = is_object($fileset_row) ? $fileset_row->fileset : null;
		} elseif (property_exists($params, 'fileset') && $misc->isValidName($params->fileset)) {
			$fileset = $params->fileset;
		}
		$client = null;
		if (property_exists($params, 'clientid')) {
			$clientid = (int) ($params->clientid);
			$client_row = $this->getModule('client')->getClientById($clientid);
			$client = is_object($client_row) ? $client_row->name : null;
		} elseif (property_exists($params, 'client') && $misc->isValidName($params->client)) {
			$client = $params->client;
		}

		$accurate = null;
		if (property_exists($params, 'accurate')) {
			$accurate_job = (int) ($params->accurate);
			$accurate = $accurate_job === 1 ? 'yes' : 'no';
		}

		$storage = null;
		if (property_exists($params, 'storageid')) {
			$storageid = (int) ($params->storageid);
			$storage_row = $this->getModule('storage')->getStorageById($storageid);
			$storage = is_object($storage_row) ? $storage_row->name : null;
		} elseif (property_exists($params, 'storage') && $misc->isValidName($params->storage)) {
			$storage = $params->storage;
		}
		$pool = null;
		if (property_exists($params, 'poolid')) {
			$poolid = (int) ($params->poolid);
			$pool_row = $this->getModule('pool')->getPoolById($poolid);
			$pool = is_object($pool_row) ? $pool_row->name : null;
		} elseif (property_exists($params, 'pool') && $misc->isValidName($params->pool)) {
			$pool = $params->pool;
		}
		$priority = property_exists($params, 'priority') ? (int) ($params->priority) : null;

		$jobid = property_exists($params, 'jobid') ? 'jobid="' . (int) ($params->jobid) . '"' : null;
		$verifyjob = null;
		if (property_exists($params, 'verifyjob') && $misc->isValidName($params->verifyjob)) {
			$verifyjob = 'verifyjob="' . $params->verifyjob . '"';
		}

		// Comment
		$comment = property_exists($params, 'comment') && $misc->isValidComment($params->comment) ? $params->comment : null;

		if (is_null($job)) {
			$this->output = JobError::MSG_ERROR_JOB_DOES_NOT_EXISTS;
			$this->error = JobError::ERROR_JOB_DOES_NOT_EXISTS;
			return;
		} else {
			$result = $this->getModule('bconsole')->bconsoleCommand(
				$this->director,
				['.jobs'],
				null,
				true
			);
			if ($result->exitcode === 0) {
				if (!in_array($job, $result->output)) {
					$this->output = JobError::MSG_ERROR_JOB_DOES_NOT_EXISTS;
					$this->error = JobError::ERROR_JOB_DOES_NOT_EXISTS;
					return;
				}
			} else {
				$this->output = $result->output;
				$this->error = $result->exitcode;
				return;
			}
		}

		$is_valid_level = is_null($level) || $misc->isValidJobLevel($level);
		if (!$is_valid_level) {
			$this->output = JobError::MSG_ERROR_INVALID_JOBLEVEL;
			$this->error = JobError::ERROR_INVALID_JOBLEVEL;
			return;
		}

		$joblevels = $misc->getJobLevels();
		$command = [
			'run',
			'job="' . $job . '"'
		];
		if (key_exists($level, $joblevels)) {
			$command[] = 'level="' . $joblevels[$level] . '"';
		}
		if (is_string($fileset)) {
			$command[] = 'fileset="' . $fileset . '"';
		}
		if (is_string($client)) {
			$command[] = 'client="' . $client . '"';
		}
		if (is_string($storage)) {
			$command[] = 'storage="' . $storage . '"';
		}
		if (is_string($pool)) {
			$command[] = 'pool="' . $pool . '"';
		}
		if (is_int($priority)) {
			$command[] = 'priority="' . $priority . '"';
		}
		if (is_string($accurate)) {
			$command[] = 'accurate="' . $accurate . '"';
		}
		if (is_string($jobid)) {
			$command[] = $jobid;
		}
		if (is_string($verifyjob)) {
			$command[] = $verifyjob;
		}
		if (is_string($comment)) {
			$command[] = 'comment="' . $comment . '"';
		}
		$command[] = 'yes';
		$run = $this->getModule('bconsole')->bconsoleCommand($this->director, $command);
		$this->output = $run->output;
		$this->error = $run->exitcode;
	}
}
