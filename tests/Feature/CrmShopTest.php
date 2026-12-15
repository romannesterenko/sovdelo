<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CrmShopTest extends TestCase {
 use RefreshDatabase;
 public function test_shop_is_optional_and_private(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'Shop A','email'=>'shop-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Shop B','email'=>'shop-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->get('/crm/shop')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk()->assertJson(['shop_enabled'=>true]);
  $this->get('/crm/shop')->assertOk()->assertSee('Онлайн-продажи');
  $this->actingAs($b)->get('/crm/shop')->assertNotFound();
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true])->assertOk()->assertJson(['shop_enabled'=>true]);
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>false])->assertOk();
  $this->get('/crm/shop')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>false,'shop_enabled'=>true])->assertOk();
  $this->get('/crm/shop')->assertNotFound();
 }
 public function test_shop_directories_are_private_versioned_and_preserved(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'a-shop@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'b-shop@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->get('/crm/shop/settings')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get('/crm/shop/settings')->assertOk()->assertSee('Торговые точки');
  $base='/crm/shop/settings/payment';
  $id=$this->postJson($base,['name'=>'Наличные','active'=>true])->assertCreated()->json('id');
  $this->postJson($base,['name'=>'Наличные','active'=>true])->assertUnprocessable();
  $this->putJson("$base/$id",['name'=>'Наличные','active'=>false,'version'=>1])->assertOk();
  $this->putJson("$base/$id",['name'=>'Наличные','active'=>true,'version'=>1])->assertStatus(409);
  $this->putJson('/crm/shop/settings/numbering',['sale_prefix'=>'S','order_prefix'=>'O','purchase_prefix'=>'P'])->assertOk();
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get('/crm/shop/settings?section=payment')->assertOk()->assertDontSee('Наличные');
  $this->putJson("$base/$id",['name'=>'Чужая','active'=>true,'version'=>2])->assertNotFound();
  $this->get('/crm/shop/settings?section=numbering')->assertOk()->assertSee('SALE');
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>false])->assertOk();
  $this->postJson($base,['name'=>'Карта','active'=>true])->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get('/crm/shop/settings?section=payment')->assertOk()->assertSee('Наличные');
  $this->assertDatabaseHas('crm_shop_directories',['id'=>$id,'active'=>false,'version'=>2]);
 }
 public function test_suppliers_are_private_versioned_and_archivable(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'Supplier A','email'=>'supplier-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Supplier B','email'=>'supplier-b@example.com','password'=>'example-password-123']);
  $base='/crm/shop/suppliers';
  $this->actingAs($a)->get($base)->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $id=$this->postJson($base,['name'=>'Wholesale A','active'=>true])->assertCreated()->json('id');
  $this->get($base)->assertOk()->assertSee('Wholesale A');
  $this->get($base.'?q=missing')->assertOk()->assertDontSee('Wholesale A');
  $this->get("$base/$id")->assertOk()->assertSee('Wholesale A');
  $this->postJson($base,['name'=>'Wholesale A','active'=>true])->assertUnprocessable();
  $this->putJson("$base/$id",['name'=>'Wholesale A','active'=>false,'version'=>1])->assertOk();
  $this->putJson("$base/$id",['name'=>'Wholesale A','active'=>true,'version'=>1])->assertStatus(409);
  $this->get($base)->assertOk()->assertDontSee('Wholesale A');
  $this->get($base.'?status=archived')->assertOk()->assertSee('Wholesale A');
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get("$base/$id")->assertNotFound();
  $this->putJson("$base/$id",['name'=>'Foreign','active'=>true,'version'=>2])->assertNotFound();
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>false])->assertOk();
  $this->get("$base/$id")->assertNotFound();
  $this->assertDatabaseHas('crm_shop_suppliers',['id'=>$id,'active'=>false,'version'=>2]);
 }
 public function test_purchase_draft_totals_duplicates_and_isolation(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'Purchase A','email'=>'purchase-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Purchase B','email'=>'purchase-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $supplier=$this->postJson('/crm/shop/suppliers',['name'=>'Supplier','active'=>true])->assertCreated()->json('id');
  $point=$this->postJson('/crm/shop/settings/point',['name'=>'Shop','active'=>true])->assertCreated()->json('id');
  $base='/crm/shop/purchases';
  $data=['supplier_id'=>$supplier,'point_id'=>$point,'invoice_number'=>'20791','invoice_date'=>'2026-12-03','extra'=>10,'items'=>[['name'=>'Paper','unit'=>'pcs','supplier_sku'=>'369/1','packages'=>1,'quantity'=>48,'price'=>19.50,'discount'=>0]]];
  $id=$this->postJson($base,$data)->assertCreated()->json('id');
  $this->assertDatabaseHas('crm_shop_purchases',['id'=>$id,'total'=>946,'status'=>'draft']);
  $this->postJson($base,$data)->assertUnprocessable();
  $this->get("$base/$id")->assertOk()->assertSee('369/1');
  $this->putJson("$base/$id/status",['version'=>1,'status'=>'ordered'])->assertOk();
  $this->putJson("$base/$id",$data+['version'=>1])->assertStatus(409);
  $this->get("$base/$id")->assertOk()->assertSee('Вернуть в черновик')->assertDontSee('Подтвердить приёмку');
  $this->postJson("$base/$id/receive",['version'=>2,'request_key'=>(string)\Illuminate\Support\Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('quantities');
  $this->putJson("$base/$id/status",['version'=>2,'status'=>'draft'])->assertOk();
  $this->assertDatabaseHas('crm_shop_purchases',['id'=>$id,'status'=>'draft','total'=>946]);
  $this->assertDatabaseHas('crm_shop_purchase_items',['purchase_id'=>$id,'supplier_sku'=>'369/1','quantity'=>48]);
  $this->get("$base/$id")->assertOk()->assertSee('Создать товары каталога');
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get("$base/$id")->assertNotFound();
  $this->postJson($base,$data)->assertUnprocessable();
 }
 public function test_invoice_upload_is_private_and_deduplicated():void {
  config(['crm.enabled'=>true]);
  \Illuminate\Support\Facades\Storage::fake('local');
  $a=User::create(['name'=>'Invoice A','email'=>'invoice-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Invoice B','email'=>'invoice-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $base='/crm/shop/invoices';
  $this->get($base)->assertOk();
  $file=fn()=>\Illuminate\Http\UploadedFile::fake()->createWithContent('invoice.pdf',"%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
  $id=$this->postJson($base,['document'=>$file()])->assertCreated()->json('id');
  $this->postJson($base,['document'=>$file()])->assertUnprocessable();
  $this->get("$base/$id/file")->assertOk();
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get("$base/$id/file")->assertNotFound();
  $this->get($base)->assertOk()->assertDontSee('invoice.pdf');
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>false])->assertOk();
  $this->get("$base/$id/file")->assertNotFound();
 }
 public function test_multi_photo_invoice_is_ordered_private_and_not_partially_recognized():void {
  config(['crm.enabled'=>true]);
  \Illuminate\Support\Facades\Storage::fake('local');
  $a=User::create(['name'=>'Pages A','email'=>'pages-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Pages B','email'=>'pages-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $base='/crm/shop/invoices';
  $files=fn()=>[\Illuminate\Http\UploadedFile::fake()->image('first.png',20,20),\Illuminate\Http\UploadedFile::fake()->image('second.png',30,30)];
  $id=$this->postJson($base,['documents'=>$files()])->assertCreated()->json('id');
  $pages=\Illuminate\Support\Facades\DB::table('crm_shop_invoice_pages')->where('invoice_id',$id)->orderBy('position')->get();
  $this->assertCount(2,$pages);$this->assertSame('first.png',$pages[0]->name);$this->assertSame('second.png',$pages[1]->name);
  $this->get("$base/$id/pages/{$pages[1]->id}")->assertOk();
  $this->postJson("$base/$id/recognize")->assertUnprocessable();
  $this->postJson($base,['documents'=>$files()])->assertUnprocessable();
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get("$base/$id/pages/{$pages[1]->id}")->assertNotFound();
  $this->getJson("$base/$id/progress")->assertNotFound();
 }
 public function test_invoice_ocr_queues_pages_and_merges_only_after_all_finish():void {
  config(['crm.enabled'=>true,'shop_ocr.driver'=>'ollama']);
  \Illuminate\Support\Facades\Storage::fake('local');
  \Illuminate\Support\Facades\Bus::fake();
  $a=User::create(['name'=>'OCR Pilot','email'=>'ocr-pilot@example.com','password'=>'example-password-123']);
  config(['shop_ocr.pilot_user_id'=>$a->id]);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $base='/crm/shop/invoices';
  $id=$this->postJson($base,['documents'=>[\Illuminate\Http\UploadedFile::fake()->image('a.png',20,20),\Illuminate\Http\UploadedFile::fake()->image('b.png',30,30)]])->assertCreated()->json('id');
  $this->postJson("$base/$id/recognize")->assertStatus(202);
  $this->postJson("$base/$id/recognize")->assertStatus(202);
  $jobs=\Illuminate\Support\Facades\Bus::dispatched(\App\Jobs\RecognizeInvoicePage::class);
  $this->assertCount(2,$jobs);
  \Illuminate\Support\Facades\Http::fake(['*'=>\Illuminate\Support\Facades\Http::response(['done'=>true,'done_reason'=>'stop','prompt_eval_count'=>2000,'eval_count'=>200,'message'=>['content'=>json_encode(['invoice_number'=>null,'invoice_date'=>null,'document_total'=>20,'items'=>[['supplier_sku'=>null,'name'=>'Товар','unit'=>null,'packages'=>null,'quantity'=>1,'price'=>10,'discount'=>null,'total'=>10]]])]])]);
  $ocr=app(\App\Services\Crm\InvoiceRecognition::class);
  $this->getJson("$base/$id/progress")->assertOk()->assertJsonPath("pages.0.ocr_status","queued");
  $jobs[0]->handle($ocr);
  $this->getJson("$base/$id/progress")->assertOk()->assertJsonPath("pages.0.ocr_status","recognized")->assertJsonPath("status","processing");
  $this->assertDatabaseHas('crm_shop_invoices',['id'=>$id,'status'=>'processing','recognition'=>null]);
  $jobs[1]->failed(new \RuntimeException('test'));
  $this->assertDatabaseHas('crm_shop_invoices',['id'=>$id,'status'=>'ocr_failed']);
  $this->postJson("$base/$id/recognize")->assertStatus(202);
  $jobs=\Illuminate\Support\Facades\Bus::dispatched(\App\Jobs\RecognizeInvoicePage::class);
  $this->assertCount(3,$jobs);$jobs[2]->handle($ocr);
  $row=\Illuminate\Support\Facades\DB::table('crm_shop_invoices')->find($id);
  $this->assertSame('recognized',$row->status);
  $this->getJson("$base/$id/progress")->assertOk()->assertJsonPath('status','recognized');
  $this->assertSame([1,2],array_column(json_decode($row->recognition,true)['items'],'source_page'));
 }
}
