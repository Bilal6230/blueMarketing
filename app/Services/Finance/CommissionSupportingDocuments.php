<?php
namespace App\Services\Finance;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

final class CommissionSupportingDocuments
{
    public function stage(int $project,?UploadedFile $file):?array
    {
        if(!$file)return null;
        abort_unless(Schema::hasColumn('commision_vouchers','supporting_documents'),409,'Supporting document migration is required.');
        Validator::make(['attachment'=>$file],['attachment'=>'required|file|mimes:pdf,jpg,jpeg,png|max:10240'])->validate();
        $mime=$file->getMimeType();
        $ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',default=>throw \Illuminate\Validation\ValidationException::withMessages(['attachment'=>'Unsupported document type.'])};
        $key=(string)Str::uuid();
        $path=$file->storeAs('commission-supporting/'.$project,$key.'.'.$ext,'local');
        if(!$path)throw new \RuntimeException('Unable to store supporting document.');
        return ['id'=>$key,'path'=>$path,'name'=>mb_substr(basename(str_replace(chr(92),'/',$file->getClientOriginalName())),0,180),'mime'=>$mime,'size'=>$file->getSize(),'actor_id'=>auth()->id(),'uploaded_at'=>now()->toIso8601String()];
    }
    public function discard(?array $document):void
    {
        if($document)Storage::disk('local')->delete($document['path']);
    }
    public function list(object $voucher):array
    {
        return json_decode((string)($voucher->supporting_documents??''),true)?:[];
    }
    public function append(int $project,int $voucher,?array $document):void
    {
        if(!$document)return;
        if(DB::transactionLevel()<1)throw new \LogicException('Document association requires transaction.');
        $row=DB::table('commision_vouchers')->where('project_id',$project)->where('id',$voucher)->whereNull('deleted_at')->lockForUpdate()->first();
        abort_unless($row&&$row->status==='draft',409,'Only an unposted draft can receive supporting documents.');
        // Do not mutate the evidence reviewed by an assigned approver.
        // Initial create and its attachment association share one transaction;
        // subsequent edits are already guarded by CommissionDraftWorkflow.
        if(!str_starts_with((string)($document['path']??''),'commission-supporting/'.$project.'/'))
            throw new \DomainException('CV_DOCUMENT_PROJECT_MISMATCH');
        $documents=$this->list($row);
        if(count($documents)>=20)throw \Illuminate\Validation\ValidationException::withMessages(['attachment'=>'A voucher may have at most 20 supporting documents.']);
        $documents[]=$document;
        DB::table('commision_vouchers')->where('project_id',$project)->where('id',$voucher)->update(['supporting_documents'=>json_encode($documents,JSON_THROW_ON_ERROR)]);
    }
    public function download(int $project,int $voucher,string $key)
    {
        $row=DB::table('commision_vouchers')->where('project_id',$project)->where('id',$voucher)->first();
        abort_unless($row,404);
        $document=collect($this->list($row))->first(fn($item)=>($item['id']??null)===$key);
        abort_unless($document&&preg_match('/^commission-supporting\/'.preg_quote((string)$project,'/').'\/[a-f0-9-]{36}\.(pdf|jpg|png)$/D',$document['path']??'')&&Storage::disk('local')->exists($document['path']),404);
        return Storage::disk('local')->download($document['path'],$document['name'],['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
