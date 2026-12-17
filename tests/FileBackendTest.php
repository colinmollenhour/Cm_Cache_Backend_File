<?php

/*
==New BSD License==

Copyright (c) 2012, Colin Mollenhour
All rights reserved.

Redistribution and use in source and binary forms, with or without
modification, are permitted provided that the following conditions are met:

    * Redistributions of source code must retain the above copyright
      notice, this list of conditions and the following disclaimer.
    * Redistributions in binary form must reproduce the above copyright
      notice, this list of conditions and the following disclaimer in the
      documentation and/or other materials provided with the distribution.
    * The name of Colin Mollenhour may not be used to endorse or promote products
      derived from this software without specific prior written permission.

THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER BE LIABLE FOR ANY
DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

require_once 'CommonExtendedBackend.php';

/**
 * @copyright  Copyright (c) 2012 Colin Mollenhour (http://colin.mollenhour.com)
 * @license    http://framework.zend.com/license/new-bsd     New BSD License
 */
class FileBackendTest extends \CommonExtendedBackend
{
    protected $_instance;
    protected $_cache_dir;

    public function __construct($name = null, array $data = array(), $dataName = '')
    {
        parent::__construct('Cm_Cache_Backend_File', $data, $dataName);
    }

    public function setUp(): void
    {
        $this->mkdir();
        $this->_instance = new Cm_Cache_Backend_File(array(
            'cache_dir' => $this->getTmpDir() . DIRECTORY_SEPARATOR,
        ));
        parent::setUp();
    }

    public function tearDown(): void
    {
        parent::tearDown();
        unset($this->_instance);
    }

    public function testConstructorBadOption()
    {
        $this->markTestSkipped();
    }
    public function testConstructorCorrectCall()
    {
        $this->markTestSkipped();
    }

    public function testGetWithANonExistingCacheIdAndANullLifeTime()
    {
        $this->_instance->setDirectives(array('lifetime' => null));
        $this->assertFalse($this->_instance->load('barbar'));
    }

    public function testSaveCorrectCallWithHashedDirectoryStructure()
    {
        $this->_instance->setOption('hashed_directory_level', 2);
        $res = $this->_instance->save('data to cache', 'foo', array('tag1', 'tag2'));
        $this->assertTrue($res);
    }

    public function testCleanModeAllWithHashedDirectoryStructure()
    {
        $this->_instance->setOption('hashed_directory_level', 2);
        $this->assertTrue($this->_instance->clean('all'));
        $this->assertFalse($this->_instance->test('bar'));
        $this->assertFalse($this->_instance->test('bar2'));
    }

    public function testSaveWithABadCacheDir()
    {
        $this->_instance->setOption('cache_dir', '/foo/bar/lfjlqsdjfklsqd/');
        $res = $this->_instance->save('data to cache', 'foo', array('tag1', 'tag2'));
        $this->assertFalse($res);
    }

    public function testSaveWithNullLifeTime2()
    {
        $res = $this->_instance->save('data to cache', 'foo', array('tag1', 'tag2'), null);
        $this->assertTrue($res);
        $metadatas = $this->_instance->getMetadatas('foo');
        $this->assertGreaterThan(time() + 99999999, $metadatas['expire']);
    }

    /**
     * A tag with no tag file is normal (it was never written, or it was cleaned). Reading
     * one must not raise a warning, even a silenced one: handlers registered with
     * set_error_handler() are still called for @-silenced errors, and some of them
     * (e.g. the Magento 2.4.5 - 2.4.8 integration test framework) turn it into a failure.
     *
     * Each case starts from the setUp() fixtures: bar (tag3, tag4), bar2 (tag3, tag1), bar3 (tag2, tag3).
     * (A loop rather than a data provider: this class's constructor drops provider data.)
     */
    public function testMissingTagFileRaisesNoWarning()
    {
        $all = array('bar', 'bar2', 'bar3');
        $cases = array(
            'matching, missing tag only' => array('getIdsMatchingTags', array(array('no_such_tag')), array(), $all),
            'matching, missing tag after existing' => array('getIdsMatchingTags', array(array('tag3', 'no_such_tag')), array(), $all),
            'not matching, missing tag' => array('getIdsNotMatchingTags', array(array('no_such_tag', 'tag4')), array('bar2', 'bar3'), $all),
            'matching any, missing tag' => array('getIdsMatchingAnyTags', array(array('no_such_tag', 'tag4')), array('bar'), $all),
            'clean matching, missing tag' => array('clean', array(Zend_Cache::CLEANING_MODE_MATCHING_TAG, array('no_such_tag')), true, $all),
            'clean matching, missing tag after existing' => array('clean', array(Zend_Cache::CLEANING_MODE_MATCHING_TAG, array('tag3', 'no_such_tag')), true, $all),
            'clean not matching, missing tag' => array('clean', array(Zend_Cache::CLEANING_MODE_NOT_MATCHING_TAG, array('no_such_tag', 'tag4')), true, array('bar')),
            'clean matching any, missing tag' => array('clean', array(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('no_such_tag', 'tag4')), true, array('bar2', 'bar3')),
        );
        foreach (array(true, false) as $locking) {
            $this->_instance->setOption('file_locking', $locking);
            foreach ($cases as $label => $case) {
                list($method, $args, $expected, $expectedIds) = $case;
                $label .= $locking ? ' (locking)' : ' (no locking)';
                $this->_instance->clean('all');
                parent::setUp();

                $result = $this->callRecordingWarnings(array($this->_instance, $method), $args, $warnings);

                $this->assertSame(array(), $warnings, $label);
                $this->assertSame($expected, is_array($result) ? $this->sorted($result) : $result, $label);
                $this->assertSame($expectedIds, $this->sorted($this->_instance->getIds()), $label);
            }
        }
    }

    /**
     * A tag file deleted by another process (e.g. a concurrent clean) must not warn either.
     * PHP < 8.3 keeps the earlier positive stat result for the file, so a bare is_file() check
     * would still report it as present and the @fopen() would warn.
     */
    public function testTagFileDeletedByAnotherProcessRaisesNoWarning()
    {
        if (!function_exists('exec')) {
            $this->markTestSkipped('exec() required');
        }
        foreach (array('getIdsMatchingTags', 'getIdsMatchingAnyTags') as $method) {
            $this->_instance->clean('all');
            parent::setUp();
            $this->assertSame(array('bar'), $this->_instance->$method(array('tag4')), $method);
            $tagFiles = glob($this->_instance->getOption('cache_dir') . '*-tags' . DIRECTORY_SEPARATOR . '*---tag4');
            $this->assertCount(1, $tagFiles, $method);

            // Unlinking in this process would clear PHP's stat cache, so do it from a child process.
            exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('exit(unlink($argv[1]) ? 0 : 1);') . ' ' . escapeshellarg($tagFiles[0]), $output, $exitCode);
            $this->assertSame(0, $exitCode, $method);

            $ids = $this->callRecordingWarnings(array($this->_instance, $method), array(array('tag4')), $warnings);
            $this->assertSame(array(), $warnings, $method);
            $this->assertSame(array(), $ids, $method);
        }
    }

    /**
     * Removing or expiring a record whose tag file has already been deleted must not warn either.
     */
    public function testRecordWithDeletedTagFileRaisesNoWarning()
    {
        $tagFiles = glob($this->_instance->getOption('cache_dir') . '*-tags' . DIRECTORY_SEPARATOR . '*---tag4');
        $this->assertCount(1, $tagFiles);
        unlink($tagFiles[0]);

        $this->assertTrue($this->callRecordingWarnings(array($this->_instance, 'remove'), array('bar'), $warnings));
        $this->assertSame(array(), $warnings);

        $this->_instance->___expire('bar2');
        $tagFiles = glob($this->_instance->getOption('cache_dir') . '*-tags' . DIRECTORY_SEPARATOR . '*---tag1');
        $this->assertCount(1, $tagFiles);
        unlink($tagFiles[0]);

        $this->assertTrue($this->callRecordingWarnings(array($this->_instance, 'clean'), array(Zend_Cache::CLEANING_MODE_OLD), $warnings));
        $this->assertSame(array(), $warnings);
        $this->assertSame(array('bar3'), $this->_instance->getIds());
        $this->assertSame(array('bar3'), $this->_instance->getIdsMatchingTags(array('tag3')));
    }

    /**
     * Call $callback with an error handler that records every error it is given, including
     * @-silenced ones, the way an error_reporting()-unaware handler would see them.
     */
    private function callRecordingWarnings($callback, array $args, &$warnings)
    {
        $warnings = array();
        set_error_handler(function ($errNo, $errStr, $errFile, $errLine) use (&$warnings) {
            $warnings[] = "$errStr in $errFile:$errLine";
            return true;
        });
        try {
            return call_user_func_array($callback, $args);
        } finally {
            restore_error_handler();
        }
    }

    private function sorted(array $values)
    {
        sort($values);
        return $values;
    }

    /**
     * Concurrent saves that create the same new tag file must not drop each other's ids.
     */
    public function testConcurrentSavesWithNewTagsKeepAllIds()
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl extension required');
        }
        $this->_instance->clean('all');
        $workers = 8;
        $tags = 300;
        $cacheDir = $this->_instance->getOption('cache_dir');
        $go = $cacheDir . 'go';
        $pids = array();
        for ($w = 0; $w < $workers; $w++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('fork failed');
            }
            if ($pid === 0) {
                $backend = new Cm_Cache_Backend_File(array('cache_dir' => $cacheDir));
                while (!file_exists($go)) {
                    usleep(100);
                }
                for ($t = 0; $t < $tags; $t++) {
                    $backend->save('data', "w{$w}_t{$t}", array("race_$t"));
                }
                // Skip PHPUnit shutdown handlers in the child
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        touch($go);
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        unlink($go);

        $missing = 0;
        for ($t = 0; $t < $tags; $t++) {
            $ids = $this->_instance->getIdsMatchingTags(array("race_$t"));
            for ($w = 0; $w < $workers; $w++) {
                if (!in_array("w{$w}_t{$t}", $ids, true)) {
                    $missing++;
                }
            }
        }
        $this->assertSame(0, $missing, "$missing ids missing from their tag files");
    }
}
