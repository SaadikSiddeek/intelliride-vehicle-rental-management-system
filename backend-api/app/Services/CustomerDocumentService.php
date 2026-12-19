<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CustomerDocumentService
{
    public function snapshot(object $row): array
    {
        return json_decode(Crypt::decryptString($row->snapshot),true,512,JSON_THROW_ON_ERROR)+['kind'=>$row->kind];
    }

    public function verificationUrl(object $row): string
    {
        $base=config('communications.frontend_url');
        if (!$base || (!app()->environment(['local','testing']) && !str_starts_with($base,'https://'))) {
            throw new RuntimeException('Configure a secure customer verification frontend URL.');
        }
        return $base.'/verify/'.Crypt::decryptString($row->verification_token);
    }

    public function verify(string $token): object
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),404);
        $row=DB::table(CustomerCommunications::TABLE)->where('verification_hash',hash('sha256',$token))->first();
        abort_unless($row,404);
        abort_if($row->revoked_at || now()->greaterThanOrEqualTo($row->verification_expires_at),410,'This verification reference is no longer active.');
        return $row;
    }

    public function ensurePdf(object $row): string
    {
        return DB::transaction(function () use ($row) {
            $locked = DB::table(CustomerCommunications::TABLE)->where('id',$row->id)->lockForUpdate()->firstOrFail();
            return $this->renderPdf($locked);
        });
    }

    private function renderPdf(object $row): string
    {
        abort_unless(in_array($row->kind,CustomerCommunicationData::DOCUMENTS,true),404);
        $disk=Storage::disk(config('communications.disk'));
        if ($row->pdf_path && $row->pdf_payload) {
            if (!$disk->exists($row->pdf_path) || hash('sha256',$disk->get($row->pdf_path)) !== $row->pdf_checksum) {
                $original = base64_decode(Crypt::decryptString($row->pdf_payload),true);
                if ($original === false || hash('sha256',$original) !== $row->pdf_checksum || !$disk->put($row->pdf_path,$original)) {
                    throw new RuntimeException('Stored document integrity check failed.');
                }
            }
            return $row->pdf_path;
        }
        $data=$this->snapshot($row);
        $url=$this->verificationUrl($row);
        $qr=(new PngWriter)->write(new QrCode($url,size:320,margin:20))->getDataUri();
        $image=$data['photo_data'] ?? null;
        $options=new Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'isJavascriptEnabled'=>false,'defaultMediaType'=>'print']);
        $pdf=new Dompdf($options);
        $pdf->loadHtml(view('communications.document',compact('data','url','qr','image'))->render());
        $pdf->setPaper('A4','portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(480,810,'Page {PAGE_NUM} / {PAGE_COUNT}',$pdf->getFontMetrics()->getFont('DejaVu Sans'),8,[0.25,0.31,0.40]);
        $bytes=$pdf->output();
        $path='documents/'.$row->id.'.pdf';
        if (!$disk->put($path,$bytes)) throw new RuntimeException('Document storage failed.');
        DB::table(CustomerCommunications::TABLE)->where('id',$row->id)->update(['pdf_path'=>$path,'pdf_payload'=>Crypt::encryptString(base64_encode($bytes)),'pdf_checksum'=>hash('sha256',$bytes),'updated_at'=>now()]);
        return $path;
    }

    public function vehicleImage(?string $path): ?string
    {
        if (!$path || !preg_match('#^vehicle_[1-9][0-9]*/[a-f0-9-]{36}\.(?:jpg|jpeg|png|webp)$#D',$path)) return null;
        try {
            $disk=Storage::disk('registered_vehicles');
            if (!$disk->exists($path)) return null;
            $bytes=$disk->get($path);
        } catch (\Throwable) { return null; }
        if (strlen($bytes)>2*1024*1024) return null;
        $size=@getimagesizefromstring($bytes);
        if (!$size || $size[0]*$size[1]>12000000) return null;
        $image=@imagecreatefromstring($bytes);
        if (!$image) return null;
        $scale=min(1,640/max(imagesx($image),imagesy($image)));
        $thumbnail=imagescale($image,max(1,(int)(imagesx($image)*$scale)),max(1,(int)(imagesy($image)*$scale)));
        if (!$thumbnail) { imagedestroy($image); return null; }
        ob_start();
        imagejpeg($thumbnail,null,80);
        $data=ob_get_clean();
        imagedestroy($thumbnail);
        imagedestroy($image);
        return 'data:image/jpeg;base64,'.base64_encode($data);
    }
}
