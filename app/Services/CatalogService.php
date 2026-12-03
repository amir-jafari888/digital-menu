<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class CatalogService {
 public function industries(bool $publishedOnly=true):array{$where=$publishedOnly?"WHERE status='published'":"WHERE status<>'disabled'";return Database::all('SELECT id,slug,name,description,status FROM industries '.$where.' ORDER BY sort_order,id');}
 public function products(?string $industrySlug=null,bool $publishedOnly=true):array{$where=$publishedOnly?"pr.status='published' AND i.status='published'":"pr.status<>'disabled' AND i.status<>'disabled'";$params=[];if($industrySlug!==null){$where.=' AND i.slug=?';$params[]=$industrySlug;}return Database::all('SELECT pr.id,pr.slug,pr.name,pr.description,pr.status,i.slug AS industry_slug FROM saas_products pr JOIN industries i ON i.id=pr.industry_id WHERE '.$where.' ORDER BY pr.sort_order,pr.id',$params);}
 public function plans(string $productSlug,bool $publishedOnly=true):array{$where=$publishedOnly?"pr.status='published' AND i.status='published' AND pl.status='published'":"pr.status<>'disabled' AND i.status<>'disabled' AND pl.status<>'disabled'";return Database::all('SELECT pl.id,pl.slug,pl.name,pl.description,pl.monthly_price,pl.yearly_price,pl.product_id FROM plans pl JOIN saas_products pr ON pr.id=pl.product_id JOIN industries i ON i.id=pr.industry_id WHERE pr.slug=? AND '.$where.' ORDER BY pl.sort_order,pl.id',[$productSlug]);}
}