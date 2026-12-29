"""Seen-red control: rewrite an INSTALLED consent.js so held scripts are all
inserted at once (no waiting for a non-async external script to load). The Pro
'blocked scripts' test's order assertion must then fail.
Usage: python3 mutate-order.py <path to installed consent.js>"""
import os, sys
p = sys.argv[1]
s = open(p).read()
a = "heldLoading = s;"
assert s.count(a) == 1, "mutation target not found exactly once"
open(p, 'w').write(s.replace(a, "heldLoading = null;"))
m = p[:-3] + ".min.js"
if os.path.exists(m):
    os.remove(m)  # Without its minified copy the plugin serves the file changed here.
print("MUTATION applied: held scripts no longer wait for load")
