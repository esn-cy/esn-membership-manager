<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Entity\Application;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\Query\ConditionInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Entity\Application\ApplicationStorage;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\omnia\Entity\EnumBackedEntityInterface;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Unit tests for ApplicationStorage.
 *
 * @covers       \Drupal\esn_membership_manager\Entity\Application\ApplicationStorage
 * @uses         \Drupal\esn_membership_manager\Entity\Application\ApplicationField
 * @uses         \Drupal\esn_membership_manager\Utility\ApprovalStatuses
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class ApplicationStorageTest extends MembershipManagerTestCase {

  private function createQueryMock(): QueryInterface&MockObject {
    $query = $this->createMock(QueryInterface::class);
    $query->method('accessCheck')->willReturnSelf();
    $query->method('condition')->willReturnSelf();
    $query->method('notExists')->willReturnSelf();
    $query->method('exists')->willReturnSelf();
    $query->method('pager')->willReturnSelf();
    $query->method('sort')->willReturnSelf();
    $query->method('count')->willReturnSelf();

    $group = $this->createMock(ConditionInterface::class);
    $group->method('condition')->willReturnSelf();
    $group->method('notExists')->willReturnSelf();
    $group->method('exists')->willReturnSelf();

    $query->method('andConditionGroup')->willReturn($group);
    $query->method('orConditionGroup')->willReturn($group);

    return $query;
  }

  public function testGetByIdentifier(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getByESNcard', 'getByPassToken'])
      ->getMock();

    $cardApp = $this->createMock(ApplicationInterface::class);
    $passApp = $this->createMock(ApplicationInterface::class);

    $cardNumber = '1234567CYPA';
    $passToken = '0123456789ABCDEF0123456789ABCDEF';

    $storage->method('getByESNcard')->with($cardNumber)->willReturn($cardApp);
    $storage->method('getByPassToken')->with($passToken)->willReturn($passApp);

    $this->assertSame($cardApp, $storage->getByIdentifier($cardNumber));
    $this->assertSame($passApp, $storage->getByIdentifier($passToken));
    $this->assertNull($storage->getByIdentifier('invalid-identifier'));
  }

  public function testGetByESNcard(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getByUniqueField'])
      ->getMock();

    $app = $this->createMock(ApplicationInterface::class);
    $other = $this->createMock(EnumBackedEntityInterface::class);

    $storage->method('getByUniqueField')->willReturnMap([
      [ApplicationField::ESNcardNumber, '1234567CYPA', $app],
      [ApplicationField::ESNcardNumber, 'other', $other],
      [ApplicationField::ESNcardNumber, 'none', NULL],
    ]);

    $this->assertSame($app, $storage->getByESNcard('1234567CYPA'));
    $this->assertNull($storage->getByESNcard('other'));
    $this->assertNull($storage->getByESNcard('none'));
  }

  public function testGetByPassToken(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getByUniqueField'])
      ->getMock();

    $app = $this->createMock(ApplicationInterface::class);
    $other = $this->createMock(EnumBackedEntityInterface::class);

    $storage->method('getByUniqueField')->willReturnMap([
      [ApplicationField::PassToken, 'TOKEN123', $app],
      [ApplicationField::PassToken, 'other', $other],
      [ApplicationField::PassToken, 'none', NULL],
    ]);

    $this->assertSame($app, $storage->getByPassToken('TOKEN123'));
    $this->assertNull($storage->getByPassToken('other'));
    $this->assertNull($storage->getByPassToken('none'));
  }

  public function testGetByPaymentLinkID(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getByUniqueField'])
      ->getMock();

    $app = $this->createMock(ApplicationInterface::class);
    $other = $this->createMock(EnumBackedEntityInterface::class);

    $storage->method('getByUniqueField')->willReturnMap([
      [ApplicationField::PaymentLinkID, 'plink_123', $app],
      [ApplicationField::PaymentLinkID, 'other', $other],
      [ApplicationField::PaymentLinkID, 'none', NULL],
    ]);

    $this->assertSame($app, $storage->getByPaymentLinkID('plink_123'));
    $this->assertNull($storage->getByPaymentLinkID('other'));
    $this->assertNull($storage->getByPaymentLinkID('none'));
  }

  public function testGetByEmailAddress(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getByUniqueField'])
      ->getMock();

    $app = $this->createMock(ApplicationInterface::class);
    $other = $this->createMock(EnumBackedEntityInterface::class);

    $storage->method('getByUniqueField')->willReturnMap([
      [ApplicationField::Email, 'test@example.com', $app],
      [ApplicationField::Email, 'other@example.com', $other],
      [ApplicationField::Email, 'none@example.com', NULL],
    ]);

    $this->assertSame($app, $storage->getByEmailAddress('test@example.com'));
    $this->assertNull($storage->getByEmailAddress('other@example.com'));
    $this->assertNull($storage->getByEmailAddress('none@example.com'));
  }

  public function testCountByEmail(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['countByField'])
      ->getMock();

    $storage->expects($this->once())
      ->method('countByField')
      ->with(ApplicationField::Email, 'test@example.com')
      ->willReturn(5);

    $this->assertEquals(5, $storage->countByEmail('test@example.com'));
  }

  public function testCountBacklogged(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn(12);
    $storage->method('getQuery')->willReturn($query);

    $this->assertEquals(12, $storage->countBacklogged());
  }

  public function testSearchEmptyResults(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query);

    $result = $storage->search('', NULL, NULL, NULL, 'ASC', 'created');
    $this->assertEquals([], $result);
  }

  public function testSearchWithSearchStatusBlacklistedAndESNcard(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn(['1', '2']);
    $storage->method('getQuery')->willReturn($query);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage->method('loadMultiple')->with(['1', '2'])->willReturn([
      '1' => $app,
      '2' => $nonApp,
    ]);

    $result = $storage->search('alice', ApprovalStatuses::Blacklisted, '1', NULL, 'ASC', 'date_paid');
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['1']);
  }

  public function testSearchStatusPendingAndPass(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn(['1']);
    $storage->method('getQuery')->willReturn($query);

    $app = $this->createMock(ApplicationInterface::class);
    $storage->method('loadMultiple')->with(['1'])->willReturn(['1' => $app]);

    $result = $storage->search('', ApprovalStatuses::Pending, NULL, '1', 'DESC', 'esncard_number');
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['1']);
  }

  public function testSearchStatusPositiveApprovedAndDefaultSort(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn(['1']);
    $storage->method('getQuery')->willReturn($query);

    $app = $this->createMock(ApplicationInterface::class);
    $storage->method('loadMultiple')->with(['1'])->willReturn(['1' => $app]);

    $result = $storage->search('', ApprovalStatuses::Approved, NULL, NULL, 'DESC', 'unknown_sort');
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['1']);
  }

  public function testSearchStatusPositiveDeliveredHighestIndex(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query = $this->createQueryMock();
    $query->method('execute')->willReturn(['1']);
    $storage->method('getQuery')->willReturn($query);

    $app = $this->createMock(ApplicationInterface::class);
    $storage->method('loadMultiple')->with(['1'])->willReturn(['1' => $app]);

    $result = $storage->search('', ApprovalStatuses::Delivered, NULL, NULL, 'ASC', 'created');
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['1']);
  }

  public function testGetUnproducedESNcards(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    // Empty case
    $query1 = $this->createQueryMock();
    $query1->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query1);

    $this->assertEquals([], $storage->getUnproducedESNcards());

    // Non-empty case with filtering of non-ApplicationInterface
    $storage2 = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query2 = $this->createQueryMock();
    $query2->method('execute')->willReturn(['1', '2']);
    $storage2->method('getQuery')->willReturn($query2);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage2->method('loadMultiple')->with(['1', '2'])->willReturn([
      '1' => $app,
      '2' => $nonApp,
    ]);

    $result = $storage2->getUnproducedESNcards();
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['1']);
  }

  public function testGetSelectedESNcards(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    // Empty case
    $query1 = $this->createQueryMock();
    $query1->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query1);

    $this->assertEquals([], $storage->getSelectedESNcards([1, 2]));

    // Non-empty case with filtering of non-ApplicationInterface
    $storage2 = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query2 = $this->createQueryMock();
    $query2->method('execute')->willReturn(['10', '20']);
    $storage2->method('getQuery')->willReturn($query2);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage2->method('loadMultiple')->with(['10', '20'])->willReturn([
      '10' => $app,
      '20' => $nonApp,
    ]);

    $result = $storage2->getSelectedESNcards([10, 20]);
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['10']);
  }

  public function testGetBacklogged(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    // Empty case
    $query1 = $this->createQueryMock();
    $query1->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query1);

    $this->assertEquals([], $storage->getBacklogged());

    // Non-empty case
    $storage2 = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query2 = $this->createQueryMock();
    $query2->method('execute')->willReturn(['5', '6']);
    $storage2->method('getQuery')->willReturn($query2);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage2->method('loadMultiple')->with(['5', '6'])->willReturn([
      '5' => $app,
      '6' => $nonApp,
    ]);

    $result = $storage2->getBacklogged();
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['5']);
  }

  public function testGet2WeekDeletions(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    // Empty case
    $query1 = $this->createQueryMock();
    $query1->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query1);

    $this->assertEquals([], $storage->get2WeekDeletions());

    // Non-empty case
    $storage2 = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query2 = $this->createQueryMock();
    $query2->method('execute')->willReturn(['7', '8']);
    $storage2->method('getQuery')->willReturn($query2);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage2->method('loadMultiple')->with(['7', '8'])->willReturn([
      '7' => $app,
      '8' => $nonApp,
    ]);

    $result = $storage2->get2WeekDeletions();
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['7']);
  }

  public function testGet1YearDeletions(): void {
    $storage = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    // Empty case
    $query1 = $this->createQueryMock();
    $query1->method('execute')->willReturn([]);
    $storage->method('getQuery')->willReturn($query1);

    $this->assertEquals([], $storage->get1YearDeletions());

    // Non-empty case
    $storage2 = $this->getMockBuilder(ApplicationStorage::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getQuery', 'loadMultiple'])
      ->getMock();

    $query2 = $this->createQueryMock();
    $query2->method('execute')->willReturn(['9', '10']);
    $storage2->method('getQuery')->willReturn($query2);

    $app = $this->createMock(ApplicationInterface::class);
    $nonApp = $this->createMock(EntityInterface::class);

    $storage2->method('loadMultiple')->with(['9', '10'])->willReturn([
      '9' => $app,
      '10' => $nonApp,
    ]);

    $result = $storage2->get1YearDeletions();
    $this->assertCount(1, $result);
    $this->assertSame($app, $result['9']);
  }

}
