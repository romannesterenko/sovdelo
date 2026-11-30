<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CrmShellTest extends TestCase {
 use RefreshDatabase;
 public function test_crm_disabled_for_authenticated_user(): void {
  config(['crm.enabled'=>false]);
  $this->actingAs(User::create(['name'=>'Тест','email'=>'crm@example.com','password'=>'example-password-123']))->get('/crm')->assertNotFound();
 }
 public function test_crm_requires_session_and_shows_empty_shell(): void {
  config(['crm.enabled'=>true]);
  $this->getJson('/crm')->assertUnauthorized();
  $this->actingAs(User::create(['name'=>'Тест','email'=>'crm@example.com','password'=>'example-password-123']))->get('/crm')->assertOk()->assertSee('Главная')->assertSee('Обзор бизнеса и ключевые показатели')->assertSee('Нет данных');
 }
}
