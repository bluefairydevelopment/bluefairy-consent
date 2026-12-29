"""Seen-red control: rewrite an INSTALLED consent.js so GA4 loads whatever the
choice (and on Reject). The 'nothing loads before consent' / Reject / GPC tests
must then fail. Usage: python3 mutate-ga.py <path to installed consent.js>"""
import os, sys
p = sys.argv[1]
s = open(p).read()
a = "loadTag( 'ga4', !! choices.analytics,"
b = "\t\tvar rec = current();\n\t\tif ( rec && gpcOn() && ! rec.g && grantsOptional( rec.c ) ) {"
for target in (a, b):
    assert s.count(target) == 1, "mutation target not found exactly once: " + target
s = s.replace(a, "loadTag( 'ga4', true,")
s = s.replace(b, "\t\tloadTags( {} );\n" + b)
open(p, 'w').write(s)
m = p[:-3] + ".min.js"
if os.path.exists(m):
    os.remove(m)  # Without its minified copy the plugin serves the file changed here.
print("MUTATION applied: GA4 loads without consent")
