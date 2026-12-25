const fs=require('fs'),assert=require('assert'),r=__dirname+'/..';
const read=f=>fs.readFileSync(r+'/'+f,'utf8'); const helper=read('core/PharmacistAccess.php'), approve=read('api/v1/approved-substitutes.php'), sales=read('api/v1/sales.php'), admin=read('api/v1/pharmacist-authorisation.php'), settings=read('settings.php'), migration=read('pharmacist-authorisation-migration.sql');
assert(helper.includes("roleSlug((string)($row['role'] ?? '')) === 'pharmacist'"));
for(const term of ['is_authorised_pharmacist','verified','license_no']) {assert(helper.includes(term));assert(approve.includes(term));assert(sales.includes(term));}
assert(approve.includes('FOR UPDATE'));assert(approve.includes('pharmacistMayApprove($current)'));assert(sales.includes('FROM users WHERE id=? FOR UPDATE'));assert(sales.includes('pharmacistMayApprove($u)'));
for(const term of ["canonicalRole((string)$a['role'])!=='Owner / Admin'",'password_verify','hash_equals','beginTransaction','rollBack','FOR UPDATE','pharmacist_authorisation_events'])assert(admin.includes(term),term);
for(const term of ['setRetailTerms','inv_retail_terms','Branches','stPharmSave','stPharmPassword'])assert(settings.includes(term),term);
assert(migration.includes('DEFAULT 0'));assert(migration.includes('ENGINE=InnoDB'));console.log('PASS authorisation static guards and preserved settings checks');
