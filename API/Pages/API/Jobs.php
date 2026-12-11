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
use Bacularis\API\Modules\JobManager;
use Bacularis\Common\Modules\Errors\JobError;

/**
 * Jobs endpoint.
 *
 * @author Marcin Haba <marcin.haba@bacula.pl>
 * @category API
 */
class Jobs extends BaculumAPIServer
{
	public function get()
	{
		$misc = $this->getModule('misc');
		$limit = $this->Request->contains('limit') && $misc->isValidInteger($this->Request['limit']) ? (int) ($this->Request['limit']) : 0;
		$age = $this->Request->contains('age') && $misc->isValidInteger($this->Request['age']) ? (int) ($this->Request['age']) : 0;
		$jobstatus = $this->Request->contains('jobstatus') ? $this->Request['jobstatus'] : '';
		$level = $this->Request->contains('level') ? $this->Request['level'] : '';
		$type = $this->Request->contains('type') ? $this->Request['type'] : '';
		$jobname = $this->Request->contains('name') && $misc->isValidName($this->Request['name']) ? $this->Request['name'] : '';
		$clientid = $this->Request->contains('clientid') ? $this->Request['clientid'] : '';
		$starttime_from = $this->Request->contains('starttime_from') && $misc->isValidBDateAndTime($this->Request['starttime_from']) ? $this->Request['starttime_from'] : '';
		$starttime_to = $this->Request->contains('starttime_to') && $misc->isValidBDateAndTime($this->Request['starttime_to']) ? $this->Request['starttime_to'] : '';
		$order_by = $this->Request->contains('order_by') && $misc->isValidName($this->Request['order_by']) ? $this->Request['order_by'] : null;
		$order_type = null;
		if ($this->Request->contains('order_type')) {
			$order_type = $this->Request['order_type'];
			if (!is_string($order_type) || !$misc->isValidOrderType($order_type)) {
				$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
				$this->error = JobError::ERROR_INVALID_COMMAND;
				return;
			}
		}
		$jobids = null;
		if ($this->Request->contains('jobids')) {
			$jobids = $misc->parsePositiveIntegerList($this->Request['jobids']);
			if (is_null($jobids)) {
				$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
				$this->error = JobError::ERROR_INVALID_COMMAND;
				return;
			}
		}
		$comment_contains = null;
		if ($this->Request->contains('comment_contains')) {
			$comment_contains = $this->Request['comment_contains'];
			if (!is_string($comment_contains) || $comment_contains === '' ||
				strlen($comment_contains) > 127 || preg_match('/[\x00-\x1F\x7F]/', $comment_contains) === 1) {
				$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
				$this->error = JobError::ERROR_INVALID_COMMAND;
				return;
			}
		}
		$view = $this->Request->contains('view') ? $this->Request['view'] : null;
		if ($view !== null && $view !== 'basic') {
			$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
			$this->error = JobError::ERROR_INVALID_COMMAND;
			return;
		}
		$job_states = $misc->getJobState();
		$job_levels = $misc->getJobLevels();
		$job_statuses = array_keys($job_states);
		$job_level_codes = array_keys($job_levels);
		$job_types = array_keys($misc->job_types);
		$statuses = $jobstatus === '' ? [] : $misc->parseCharacterList($jobstatus, $job_statuses);
		$levels = $level === '' ? [] : $misc->parseCharacterList($level, $job_level_codes);
		$types = $type === '' ? [] : $misc->parseCharacterList($type, $job_types);
		if (is_null($statuses) || is_null($levels) || is_null($types)) {
			$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
			$this->error = JobError::ERROR_INVALID_COMMAND;
			return;
		}
		if ($this->Request->contains('order_by') || $order_type) {
			$jr = new ReflectionClass(\Bacularis\API\Modules\JobRecord::class);
			$ob = strtolower($order_by ?? '');
			$property = $jr->hasProperty($ob) ? $jr->getProperty($ob) : null;
			$declaring_class = $property ? $property->getDeclaringClass() : null;
			if (is_null($declaring_class) ||
				$declaring_class->getName() !== \Bacularis\API\Modules\JobRecord::class) {
				$this->output = JobError::MSG_ERROR_INVALID_COMMAND;
				$this->error = JobError::ERROR_INVALID_COMMAND;
				return;
			}
		}

		if (!empty($clientid) && !$misc->isValidId($clientid)) {
			$this->output = JobError::MSG_ERROR_CLIENT_DOES_NOT_EXISTS;
			$this->error = JobError::ERROR_CLIENT_DOES_NOT_EXISTS;
			return;
		}

		$client = $this->Request->contains('client') ? $this->Request['client'] : '';
		if (!empty($client) && !$misc->isValidName($client)) {
			$this->output = JobError::MSG_ERROR_CLIENT_DOES_NOT_EXISTS;
			$this->error = JobError::ERROR_CLIENT_DOES_NOT_EXISTS;
			return;
		}

		$params = [];
		if ($jobids !== null) {
			$params['Job.JobId'] = [[
				'operator' => 'IN',
				'vals' => $jobids
			]];
		}
		if ($comment_contains !== null) {
			$params['Job.Comment'] = [[
				'operator' => 'LIKE_LITERAL',
				'vals' => $comment_contains
			]];
		}

		if (count($statuses) > 0) {
			$params['Job.JobStatus'] = [[
				'operator' => 'OR',
				'vals' => $statuses
			]];
		}
		if (count($levels) > 0) {
			$params['Job.Level'] = [[
				'operator' => 'OR',
				'vals' => $levels
			]];
		}
		if (count($types) > 0) {
			$params['Job.Type'] = [[
				'operator' => 'OR',
				'vals' => $types
			]];
		}

		$bconsole = $this->getModule('bconsole');
		$result = $bconsole->bconsoleCommand(
			$this->director,
			['.jobs'],
			null,
			true
		);
		if ($result->exitcode === 0) {
			$vals = [];
			if (!empty($jobname)) {
				if (in_array($jobname, $result->output)) {
					$vals = [$jobname];
				} else {
					$this->output = JobError::MSG_ERROR_JOB_DOES_NOT_EXISTS;
					$this->error = JobError::ERROR_JOB_DOES_NOT_EXISTS;
					return;
				}
			} else {
				$vals = $result->output;
			}
			if (count($vals) == 0) {
				// no $vals criteria means that user has no job resources assigned.
				$this->output = [];
				$this->error = JobError::ERROR_NO_ERRORS;
				return;
			}

			$params['Job.Name'] = [[
				'operator' => 'IN',
				'vals' => $vals
			]];

			$error = false;
			// Client name and clientid filter
			if (!empty($client) || !empty($clientid)) {
				$result = $this->getModule('bconsole')->bconsoleCommand($this->director, ['.client']);
				if ($result->exitcode === 0) {
					array_shift($result->output);
					$cli = null;
					if (!empty($client)) {
						$cli = $this->getModule('client')->getClientByName($client);
					} elseif (!empty($clientid)) {
						$cli = $this->getModule('client')->getClientById($clientid);
					}
					if (is_object($cli) && in_array($cli->name, $result->output)) {
						$params['Job.ClientId'] = [[
							'operator' => 'AND',
							'vals' => [$cli->clientid]
						]];
					} else {
						$error = true;
						$this->output = JobError::MSG_ERROR_CLIENT_DOES_NOT_EXISTS;
						$this->error = JobError::ERROR_CLIENT_DOES_NOT_EXISTS;
					}
				} else {
					$error = true;
					$this->output = $result->output;
					$this->error = $result->exitcode;
				}
			}

			// Time range filters
			if ($age > 0) {
				$t = time() - $age;
				$params['Job.StartTime'] = [[
					'operator' => '>=',
					'vals' => date('Y-m-d H:i:s', $t)
				]];
			} elseif ($starttime_from || $starttime_to) {
				$params['Job.StartTime'] = [];
				if ($starttime_from) {
					$params['Job.StartTime'][] = [
						'operator' => '>=',
						'vals' => $starttime_from
					];
				}
				if ($starttime_to) {
					$params['Job.StartTime'][] = [
						'operator' => '<=',
						'vals' => $starttime_to
					];
				}
			}

			if ($error === false) {
				$job_mod = $this->getModule('job');
				$jobs = $view === 'basic' ?
					$job_mod->getBasicJobs($params, $limit, $order_by, $order_type) :
					$job_mod->getJobs($params, $limit, $order_by, $order_type);
				$this->output = $jobs;
				$this->error = JobError::ERROR_NO_ERRORS;
			}
		} else {
			$this->output = $result->output;
			$this->error = $result->exitcode;
		}
	}
}
