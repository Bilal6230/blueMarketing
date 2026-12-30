<?php

namespace App\Services\Correspondence;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Supplemental document data lives in the existing JSON envelope; no new schema.
 * Attachments are bounded, encrypted and only returned through the scoped download route. */
final class RegisterMetadata
{
    public const INWARD = 'Received';

    public static function outward(int $project): Builder
    {
        return DB::table('correspondence_letters')->where('project_id',$project)
            ->whereNull('notice_booking_id')->where('status','<>',self::INWARD);
    }

    public static function inward(int $project): Builder
    {
        return DB::table('correspondence_letters')->where('project_id',$project)
            ->whereNull('notice_booking_id')->where('status',self::INWARD);
    }

    public static function decode(?string $value): array
    {
        return json_decode($value ?? '{}',true,512,JSON_THROW_ON_ERROR) ?: [];
    }

    public static function people(int $project, bool $signatories = false): array
    {
        return User::query()->where('status_id',1)->whereNull('deleted_at')
            ->where(fn($q)=>$q->where('project_id',$project)->orWhereHas('roles',fn($role)=>$role->where('name','superadmin')))
            ->orderBy('name')->get()->filter(fn($user)=>!$signatories||$user->can('correspondence letter issue'))
            ->map(fn($user)=>['id'=>(int)$user->id,'name'=>$user->name])->values()->all();
    }

    public static function person(int $project, int $id, bool $signatory = false): array
    {
        foreach(self::people($project,$signatory) as $person)if($person['id']===$id)return $person;
        throw ValidationException::withMessages([$signatory?'signatory_id':'assignee_id'=>'Select an eligible active project user.']);
    }

    public static function attachments(array $input): array
    {
        abort_unless(count($input)<=3,422,'Select at most three attachments.');
        $total=0;$out=[];
        foreach($input as $item){
            $bytes=base64_decode($item['content']??'',true);
            if(!is_string($bytes)||$bytes===''||strlen($bytes)>2*1024*1024)
                throw ValidationException::withMessages(['attachments'=>'Each attachment must be 2 MB or less.']);
            $total+=strlen($bytes);
            abort_unless($total<=4*1024*1024,422,'Attachments must total 4 MB or less.');
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',default=>null};
            abort_unless($ext!==null,422,'Only PDF, JPEG and PNG attachments are supported.');
            $name=preg_replace('/[^\pL\pN ._-]/u','_',pathinfo((string)($item['name']??'attachment'),PATHINFO_FILENAME));
            $name=mb_substr(trim($name?:'attachment'),0,100).'.'.$ext;
            $out[]=['id'=>bin2hex(random_bytes(16)),'name'=>$name,'mime'=>$mime,'size'=>strlen($bytes),'encrypted'=>Crypt::encryptString(base64_encode($bytes))];
        }
        return $out;
    }

    public static function publicFiles(array $files): array
    {
        return array_map(fn($f)=>array_intersect_key($f,array_flip(['id','name','mime','size'])),$files);
    }

    public static function publicMetadata(array $metadata): array
    {
        $out=array_intersect_key($metadata,array_flip(['direction','cc','your_reference','signatory','assignee','reply_to','enclosures','recipient_email','recipient_phone']));
        $out['attachments']=self::publicFiles($metadata['attachments']??[]);
        return $out;
    }

    public static function publicEvents(array $events): array
    {
        foreach($events as &$event)if(isset($event['details']['proof']))$event['details']['proof']=self::publicFiles($event['details']['proof']);
        return $events;
    }

    public static function download(object $row,string $id)
    {
        $files=self::decode($row->notice_data??null)['attachments']??[];
        foreach(self::decode($row->events??null) as $event)foreach($event['details']['proof']??[] as $proof)$files[]=$proof;
        foreach($files as $file)if(hash_equals($file['id'],$id)){
            $bytes=base64_decode(Crypt::decryptString($file['encrypted']),true);
            abort_unless(is_string($bytes)&&strlen($bytes)===$file['size'],404);
            return response($bytes,200,['Content-Type'=>$file['mime'],'Content-Disposition'=>'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/','_',$file['name']).'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }
        abort(404);
    }
}
