const {test,expect}=require('@playwright/test');
const {execFileSync}=require('node:child_process');

for (const endpoint of ['exam_results.php','exam_results_ajax.php']) {
    test('Retired '+endpoint+' returns Gone before loading any application services',async()=>{
        const response=execFileSync(process.env.PHP_BINARY || (process.platform==='win32'?'C:/xampp/php/php.exe':'php'),
            ['-r',`
                register_shutdown_function(static function () {
                    echo "\\n".http_response_code()." ".count(get_included_files());
                });
                require '../student_management/${endpoint}';
            `],{encoding:'utf8'});
        expect(response.trim()).toMatch(/410 1$/);
    });
}
