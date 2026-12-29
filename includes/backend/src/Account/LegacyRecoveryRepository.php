<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;
use WebEngine\Backend\Game\Schema;

/** Adapt existing workflow persistence; never introduces a second recovery table or writer. */
final class LegacyRecoveryRepository implements RecoveryRepository
{
    private WorkflowRepository $repository;
    public function __construct(WorkflowRepository $repository) { $this->repository=$repository; }
    public function accountByEmail($email): ?array
    {
        if (!$this->repository->emailExists($email)) return null;
        $id=$this->repository->retrieveUserIDbyEmail($email);
        if ($id===null || $id==='' || $id===false) return null;
        $row=$this->repository->accountInformation($id);
        if (!is_array($row)) return null;
        return ['id'=>$row[Schema::reviewed('_CLMN_MEMBID_','memb_guid')],
            'username'=>$row[Schema::reviewed('_CLMN_USERNM_','memb___id')],
            'email'=>$row[Schema::reviewed('_CLMN_EMAIL_','mail_addr')] ?? ''];
    }
    public function accountById($id): ?array
    {
        $row=$this->repository->accountInformation($id);
        return is_array($row) ? ['id'=>$id,'username'=>$row[Schema::reviewed('_CLMN_USERNM_','memb___id')]] : null;
    }
    public function saveRequest($id,string $token,int $date): bool { return (bool)$this->repository->addRecoveryRequest($id,$token,$date); }
    public function pendingRequest($id): ?array { return $this->repository->recoveryRequest($id); }
    public function removeRequest($id): bool { return (bool)$this->repository->removeRecoveryRequest($id); }
    public function changePassword($id,string $username,$password): bool { return (bool)$this->repository->changePassword($id,$username,$password); }
}
