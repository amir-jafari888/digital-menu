<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class CatalogService {
    public function industries(bool $publishedOnly=true): array {
        return Database::all('SELECT id,slug,name,description,status FROM industries'.($publishedOnly?" WHERE status='published'":'').' ORDER BY sort_order,id');
    }
    public function products(?string $industrySlug=null,bool $publishedOnly=true): array {
        $w=[];$p=[];if($publishedOnly)$w[]="pr.status='published'";if($industrySlug!==null){$w[]='i.slug=?';$p[]=$industrySlug;}
        return Database::all('SELECT pr.id,pr.slug,pr.name,pr.description,pr.status,i.slug AS industry_slug FROM products pr JOIN industries i ON i.id=pr.industry_id'.($publishedOnly ? \" WHERE pr.status='published' AND i.status='published'\" : \" WHERE pr.status<>'disabled' AND i.status<>'disabled'\").' ORDER BY pr.sort_order,pr.id',$p);
    }
    public function plans(string $productSlug,bool $publishedOnly=true): array {
        $filter=$publishedOnly ? \"pr.status='published' AND i.status='published' AND pl.status='published'\" : \"pr.status<>'disabled' AND i.status<>'disabled' AND pl.status<>'disabled'\";
        return Database::all('SELECT pl.id,pl.slug,pl.name,pl.description,pl.monthly_price,pl.yearly_price,pl.product_id FROM plans pl JOIN products pr ON pr.id=pl.product_id JOIN industries i ON i.id=pr.industry_id WHERE pr.slug=? AND '.$filter.' ORDER BY pl.sort_order,pl.id',[$productSlug]);
    }
}