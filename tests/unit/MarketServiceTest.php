<?php

namespace OCA\Market\Tests\Unit;

// Modified by BW-Tech GmbH for owncloud.online (PHP 8.4).

use OCA\Market\HttpService;
use OCA\Market\VersionHelper;
use OCP\App\AppManagerException;
use OCP\App\AppUpdateNotFoundException;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IL10N;
use OCP\App\IAppManager;
use OCA\Market\MarketService;
use OCP\Security\ISecureRandom;
use Test\TestCase;

class MarketServiceTest extends TestCase {
	/** @var MarketService */
	private $marketService;
	/** @var HttpService | \PHPUnit\Framework\MockObject\MockObject $cacheFactoryMock */
	private $httpService;
	/** @var VersionHelper | \PHPUnit\Framework\MockObject\MockObject $cacheFactoryMock */
	private $versionHelper;
	/** @var IAppManager | \PHPUnit\Framework\MockObject\MockObject */
	private $appManager;
	/** @var IConfig | \PHPUnit\Framework\MockObject\MockObject $configMock */
	private $config;

	public function setUp(): void {
		$this->httpService = $this->createMock(HttpService::class);
		$this->versionHelper = $this->createMock(VersionHelper::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->config = $this->createMock(IConfig::class);
		$rng = $this->createMock(ISecureRandom::class);
		/** @var IL10N | \PHPUnit\Framework\MockObject\MockObject $l10nMock */
		$l10nMock = $this->createMock(IL10N::class);
		$l10nMock->method('t')->willReturnArgument(0);
		$this->marketService = new MarketService(
			$this->httpService,
			$this->versionHelper,
			$this->appManager,
			$this->config,
			$l10nMock,
			$rng
		);
	}

	/**
	*/
	public function testInstallWithInternetConnectionDisabled() {
		$this->expectException(\OCP\App\AppManagerException::class);

		$this->appManager->method('getAllApps')->willReturn([]);
		$this->appManager->method('canInstall')->willReturn(true);
		$this->httpService->method('getApps')->willThrowException(
			new AppManagerException()
		);
		$this->marketService->installApp('fubar');
	}

	/**
	*/
	public function testUpdateWithInternetConnectionDisabled() {
		$this->expectException(\OCP\App\AppManagerException::class);

		$this->appManager->method('getAllApps')->willReturn([]);
		$this->appManager->method('canInstall')->willReturn(true);
		$this->marketService->updateApp('files');
	}

	/**
	 * @dataProvider providesMarketMethods
	 */
	public function testInstallNotPossible($method) {
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Installing apps is not supported because the app folder is not writable.');

		$this->appManager->method('getAllApps')->willReturn([]);
		$this->appManager->method('canInstall')->willReturn(false);
		$this->marketService->$method('test');
	}

	/**
	 */
	public function testInstallAppChecksLicenseOnLatestRelease() {
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Please enter a license-key in to config.php');

		$this->versionHelper->method('compare')->willReturn(true);
		$this->appManager->method('getAllApps')->willReturn([]);
		$this->appManager->method('canInstall')->willReturn(true);
		$this->httpService->method('getApps')->willReturn(
			[
				'some_app' => [
					'id' => 'some_app',
					'releases' => [
						['license' => 'ownCloud Commercial License'],
						['license' => 'agplv2']
					]
				]
			]
		);
		$this->marketService->installApp('some_app');
	}

	public function providesMarketMethods() {
		return [
			['installApp'],
			['uninstallApp'],
			['updateApp']
		];
	}

	public function testUpdateToVersion() {
		$appId = 'some_app';
		$this->appManager->expects($this->any())
			->method('canInstall')
			->willReturn(true);
		$this->appManager->expects($this->any())
			->method('getAllApps')
			->willReturn([$appId]);
		$this->appManager->expects($this->any())
			->method('getAppInfo')
			->willReturn(
				['id' => $appId, 'version' => '1.1']
			);
		$this->httpService->expects($this->any())
			->method('getApps')
			->willReturn(
				[
					[	'id' => $appId,
						'releases' => [
							[
								'version' => '1.1',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
							[
								'version' => '1.2.3',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'hit',
								'checksum' => 'sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'
							],
							[
								'version' => '1.3',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
						]
					]
				]
			);
		$this->httpService->expects($this->once())->method('downloadApp')
			->with('hit', $this->anything());
		$this->appManager->method('readAppPackage')->willReturn(['id' => $appId, 'version' => '1.2.3']);
		$this->appManager->expects($this->once())->method('updateApp');

		$this->versionHelper->method('compare')->willReturn(false);
		$this->marketService->updateApp('some_app', '1.2.3');
	}

	/**
	 * Installiert ist 2.0.0; der Katalog führt ältere und neuere Releases.
	 */
	private function givenInstalledVersionWithOlderAndNewerReleases(string $appId): void {
		$this->appManager->method('canInstall')->willReturn(true);
		$this->appManager->method('getAllApps')->willReturn([$appId]);
		$this->appManager->method('getAppInfo')->willReturn(['id' => $appId, 'version' => '2.0.0']);
		$releases = [];
		foreach (['1.0.0', '1.9.9', '2.0.0', '2.1.0'] as $version) {
			$releases[] = [
				'version' => $version,
				'platformMin' => null,
				'platformMax' => null,
				'download' => 'https://marketplace.example.test/downloads/' . $appId . '-' . $version . '.tar.gz',
				'checksum' => 'sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
			];
		}
		$this->httpService->method('getApps')->willReturn([['id' => $appId, 'releases' => $releases]]);
		$this->versionHelper->method('compare')->willReturn(false);
	}

	public function providesTargetVersionsThatAreNotNewer() {
		return [
			'older' => ['1.0.0'],
			'older minor' => ['1.9.9'],
			'installed' => ['2.0.0'],
		];
	}

	/**
	 * Audit 05.12.2026: Eine Zielversion (toVersion) darf nicht älter sein als
	 * die installierte - sonst kämen behobene Lücken zurück, und der Kern baute
	 * das Schema auf den alten Stand zurück.
	 *
	 * @dataProvider providesTargetVersionsThatAreNotNewer
	 */
	public function testUpdateRefusesATargetVersionThatIsNotNewer(string $target) {
		$this->givenInstalledVersionWithOlderAndNewerReleases('some_app');
		$this->httpService->expects($this->never())->method('downloadApp');
		$this->appManager->expects($this->never())->method('updateApp');

		$this->expectException(AppUpdateNotFoundException::class);
		$this->marketService->updateApp('some_app', $target);
	}

	public function testUpdateToANewerTargetVersionStillWorks() {
		$this->givenInstalledVersionWithOlderAndNewerReleases('some_app');
		$this->httpService->expects($this->once())->method('downloadApp')
			->with('https://marketplace.example.test/downloads/some_app-2.1.0.tar.gz', $this->anything());
		$this->appManager->method('readAppPackage')->willReturn(['id' => 'some_app', 'version' => '2.1.0']);
		$this->appManager->expects($this->once())->method('updateApp');

		$this->marketService->updateApp('some_app', '2.1.0');
	}

	/**
	 * Katalog-Attrappe mit einem Release 2.0.0 für $appId.
	 */
	private function givenCatalogRelease(string $appId, array $release): void {
		$this->appManager->method('canInstall')->willReturn(true);
		$this->appManager->method('getAllApps')->willReturn([$appId]);
		$this->appManager->method('getAppInfo')->willReturn(['id' => $appId, 'version' => '1.0.0']);
		$this->httpService->method('getApps')->willReturn([
			['id' => $appId, 'releases' => [\array_merge([
				'version' => '2.0.0',
				'platformMin' => null,
				'platformMax' => null,
				'download' => 'https://marketplace.example.test/downloads/' . $appId . '-2.0.0.tar.gz',
				'checksum' => 'sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
			], $release)]],
		]);
		$this->versionHelper->method('compare')->willReturn(false);
	}

	public function testUpdateRefusesAPackageOfAnotherApp() {
		$this->givenCatalogRelease('some_app', []);
		$this->appManager->method('readAppPackage')->willReturn(['id' => 'files_sharing', 'version' => '2.0.0']);
		$this->appManager->expects($this->never())->method('updateApp');

		$this->expectException(AppManagerException::class);
		$this->marketService->updateApp('some_app');
	}

	public function testUpdateRefusesAPackageWithAnotherVersion() {
		$this->givenCatalogRelease('some_app', []);
		$this->appManager->method('readAppPackage')->willReturn(['id' => 'some_app', 'version' => '1.9.0']);
		$this->appManager->expects($this->never())->method('updateApp');

		$this->expectException(AppManagerException::class);
		$this->marketService->updateApp('some_app');
	}

	public function testUpdateFromTheMarketplaceRequiresAChecksum() {
		$this->givenCatalogRelease('some_app', ['checksum' => null]);
		$this->appManager->method('readAppPackage')->willReturn(['id' => 'some_app', 'version' => '2.0.0']);
		$this->appManager->expects($this->never())->method('updateApp');

		$this->expectException(AppManagerException::class);
		$this->marketService->updateApp('some_app');
	}

	public function testLocalCatalogMayGoWithoutChecksum() {
		$this->givenCatalogRelease('some_app', ['checksum' => null]);
		$this->httpService->method('isLocalCatalog')->willReturn(true);
		$this->appManager->method('readAppPackage')->willReturn(['id' => 'some_app', 'version' => '2.0.0']);
		$this->appManager->expects($this->once())->method('updateApp');

		$this->marketService->updateApp('some_app');
	}

	public function testRecentVersionIsInstalled() {
		$appId = 'some_app';
		$this->appManager->expects($this->any())
			->method('canInstall')
			->willReturn(true);
		$this->appManager->expects($this->any())
			->method('getAllApps')
			->willReturn([]);
		$this->appManager->expects($this->any())
			->method('getAppInfo')
			->willReturn([]);
		$this->httpService->expects($this->any())
			->method('getApps')
			->willReturn(
				[
					[	'id' => $appId,
						'releases' => [
							[
								'version' => '1.1',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
							[
								'version' => '3.2.3',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'hit',
								'checksum' => 'sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'
							],
							[
								'version' => '2.3.0',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
						]
					]
				]
			);
		$this->httpService->expects($this->once())->method('downloadApp')
			->with('hit', $this->anything());
		$this->appManager->method('readAppPackage')->willReturn(['id' => $appId, 'version' => '3.2.3']);
		$this->appManager->expects($this->once())->method('installApp');

		$this->versionHelper->method('compare')->willReturn(false);
		$this->marketService->installApp($appId);
	}

	public function testGetUpdateVersions() {
		$versionHelper = new VersionHelper();
		$appId = 'some_app';
		$this->appManager->method('canInstall')
			->willReturn(true);
		$this->appManager->method('getAllApps')
			->willReturn([$appId]);
		$this->appManager->method('getAppInfo')
			->willReturn(
				['id' => $appId, 'version' => '1.1']
			);
		$this->httpService->method('getApps')
			->willReturn(
				[
					[	'id' => $appId,
						'releases' => [
							[
								'version' => '1.1',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
							[
								'version' => '1.1.1',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
							[
								'version' => '3.2.3',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'hit'
							],
							[
								'version' => '2.3.0',
								'license' => 'agpl',
								'platformMin' => null,
								'platformMax' => null,
								'download' => 'miss'
							],
						]
					]
				]
			);
		$this->versionHelper->method('isSameMajorVersion')
			->willReturnCallback([$versionHelper, 'isSameMajorVersion']);
		$updatesAvailable = $this->marketService->getAvailableUpdateVersions($appId);
		$this->assertEquals('1.1.1', $updatesAvailable['minor']);
		$this->assertEquals('3.2.3', $updatesAvailable['major']);
	}

	/**
	 */
	public function testMarketAppCanNotBeUninstalled() {
		$this->expectException(\OCP\App\AppManagerException::class);
		$this->expectExceptionMessage('Market app can not uninstall itself.');

		$this->appManager->method('canInstall')
			->willReturn(true);

		$this->appManager->method('isShipped')
			->willReturn(false);

		$this->marketService->uninstallApp('market');
	}

	/**
	 * Mehrere Webknoten teilen sich den App-Ordner über ein Netzlaufwerk: Ein
	 * Knoten sieht den Ordner einer gerade installierten App kurz noch nicht.
	 */
	public function testFreshlyInstalledAppCountsAsInstalledBeforeThisNodeSeesItsCode() {
		$this->appManager->method('getAllApps')->willReturn(['fresh']);
		$this->appManager->method('getAppInfo')->willReturn(null);
		$this->config->method('getAppValue')->willReturnMap([
			['market', 'recent_fresh', '', 'installed:' . \time()],
			['fresh', 'installed_version', '', '1.2.3'],
		]);

		$this->assertSame(['id' => 'fresh', 'version' => '1.2.3'], $this->marketService->getInstalledAppInfo('fresh'));
		$this->assertTrue($this->marketService->isAppInstalled('fresh'));
	}

	public function testRemovedAppDoesNotCountAsInstalledWhileThisNodeStillSeesItsCode() {
		$this->appManager->method('getAllApps')->willReturn(['gone']);
		$this->appManager->method('getAppInfo')->willReturn(['id' => 'gone', 'version' => '1.0.0']);
		$this->config->method('getAppValue')->willReturnMap([
			['market', 'recent_gone', '', 'removed:' . \time()],
		]);

		$this->assertNull($this->marketService->getInstalledAppInfo('gone'));
	}

	public function testExpiredMarkIsDroppedAndTheFileSystemDecidesAgain() {
		$this->appManager->method('getAllApps')->willReturn(['old']);
		$this->appManager->method('getAppInfo')->willReturn(null);
		$this->config->method('getAppValue')->willReturnMap([
			['market', 'recent_old', '', 'installed:' . (\time() - 1000)],
			['old', 'installed_version', '', '1.2.3'],
		]);
		$this->config->expects($this->once())->method('deleteAppValue')->with('market', 'recent_old');

		$this->assertNull($this->marketService->getInstalledAppInfo('old'));
	}
}
