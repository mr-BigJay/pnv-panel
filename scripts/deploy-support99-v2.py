"""PNV #99 selective support history deployment."""
import base64,zlib,re
import fcntl, hashlib, json, os, shutil, subprocess, sys, tempfile
from pathlib import Path

root = Path('/var/www/html')
home = Path('/root')
latest = home/'pnv-support99-last'
assets=json.loads(zlib.decompress(base64.b64decode(b'eNq9PGtzG8eRf2UsM1kgxpukJAIkeLZEx0pkSREpV11RDGqBHRAbAbu43QUphpIrdvlVdfpydXffripfrk62kpgn23e5VKr8Ib8ClL75F+QnXHfPY2d2FyTl+E4uk8A8enp6+jXdPTy+5HoTP6iHkcejXuJPeG06ml5qs0vrm/DhfhDxf5j5Ee+FwYAzz48Cd8JLvd71G3d7vXLNqU+Dg57nJrzXD8MkTiJ3igCczvkzadbY76vx94PhLBgkfhgwAHobEbo2DgcPSm4UuUdsKQoPy20mvhzfDxj8W/Lg8wZLIn9SgjnX/X0/iXfCm27iB6USYOMH++USztxd2WObm8xxyuVyR04eIPQLTl/NT09imNtQ32I+CAMPm4buOOay2R+y0jTi+72JmwxGJef9X5bu3/eOVx6Xd+vVPfrcrLSy35bev+5UaHPwc1IWoPDfj3/MTGj1X5Y227uN5t4mTH3U2m1Ul/fK0FBd3YMG6NOfy5tLdYJJey6XFQENIsZT2G4yLDk/aqx49R81WuIHTprsNvfoV0v8glU6xnwiBNDvjhvF/Dqc6g6w0U6IP+PEnUxLuELNYU5NLm9MRgIhgHUgJXv0CL7gYqy7wZpXGg22yZBLSs7f1yd1QAVGllkb13o7jIAIP3PH7tjHJREIbOu1jQ3aTzlzPJkjimd9ON3eIJwFSUkgVWFO2ymzDQDQkpMeKybj0zD2E5iHQLsaKOL+mupVK07ch6VGhZWAlpJ1rhLrNDTjRDyZRQHbTTFzktjZ6MJ8QEKCw+/yY8UYiNQQQ4E0i8gAFHK++82/OOZElOz8xB0+itwAD6pEq+utAqMpcmlwAtoe7OJxVlhv8UM4ahLZWIrrj5dIpcQgsgeh7ymGG4YRdwcjOGfRzdwYhvIgifDM6PeuI5QRHYuzJ3jLUAdqFNDCdTQnzoKYJ7JPt8VhlKiVKgyYMfEHTCFeWnIrS/2yIQnyZEpL/QwOu3hCe8CkXbbkFvYZQor/NtusRCyAoPzA4w/ldNHo6kaF6uNyEV1p19skQ1IJHo54ACQVukkRVTAidklk1E6c9XjqBmwwduN44/4lgEjA7l/qzr86/Xj+9PQTdvoJ/Pp4/s38y/l/rddxeNexGXUxEKdWkqsqrgVWZ87pZ/On8+cvn8y/cpB35r+bfz5/xuYn8+fzL6nv6/kzxyBYzVnvez6aCAA/TiKCrAAjw++B8vjLH5luJGaGxvU6zOsaWBcT8Of8qLQ09oMHxYSz9fMoSabxZrteL+261V83qmu16t4bZdSloEbfKG/WQXfovp7s261vvr73aKn8vu9UyJoo4yGWrYAST88kQ14YmYTj8JBHQveBaXwEO0Vlu3BHt8CUKkFbmrpHE2D7OGcc0eCiStrd62SFT81B8Vua2ubgAT8yZI6IN929ouxfVnfjaNAWtGsYt6bGkSp25s+At06AFU4cc9RlPWpDjJo/ffkERzFgxBPHwifdyi7MbOzt7eKae8puQ1uzALfHtgof+mMOM4q8kD6eaG8Wu/u8NwDq8Nqv4jBwtJOATTDVj3tAPM/tj0FXIrgysDqO7HmgJz1ewrbePk/AqgQJ0lYOA4aYcVSi+hiUARC7qoglFh/2DQ+g+cmRPu8KA19rDA4RD/hhRR760jgMH8ymORbPrIJGTIxUGyw8bgEbdtgExLNnv7s0CuOksuR7CI4/nI5x/8C1FQSG7Kt9JD5x/TGuiatsyhMjTHZNvofeMihSGu1o3minskKbQDgCIKpXjWKpiDs0iByTlC3rTXDB71igBFCgaQzIr8LBESrT0pwaTx4P3CmOUsYGzExc3uiOksk4nvKB744HI/CToLWydWun94t7t3e2ttkjhl+27721vXNj597OVsW5t/N29WpKyLHb50RIMKWbKc1rgB4eRhm2XnOqoDegH3Xu5/OT089Avc+/QTTnX59+qlEEdkdAgnxo6H0vlRsg0Xp/liTAf8nRlINCFt/uX9IGAOZfC6dHbyXYCIw5xlEvvjj99uUTtj3r37gOzeDzj/3BA+gYwNC7uBR2eaVk5MdlGIDGuwqQfA/GANqCbiXABYRSGADVRFsvk7YnVLpOim6bke1YMBw7srbM8w9MU6aEC5YkI6T2g6ZN8hoTfMlOvz395PQjMmmSA4Rl++43T1BrAYVzqBPnaFRqSHr8Bjgoc3WpwuQNLJ5Np+CuVIFASRgd1QZxjNew16dRiHrkHThlVotHx/3wYTX2fw0i3u6TI1KFls6h7yWjNsApXW41pg8ra5cPDsudqet5OLDBmpenD+lHBxzU6oj7+6OkvdbwDkad8IBHQxDE6iFc3tpucARGNuKdvjt4sB+Bh+y1X2/w5lprrTMAeY3ar/PhcHU47AxBz7WbK9OH9WbtCrtz6703cR+VHXcUTtxK7AZxNeaRP4RdAt7sJ8WYy94R6FYeVeDjjWAY4u93oAV/3wQLeuz58XTsHrWHY/6wA77uflD1Ez6J2wM4Ph51fjWLE394VJW6tw0ewYBX+zw55Dzo7MO+rk7tpY4VbXAH4NLjbhA73m5eUUMRlXRcAynYAgqalGleaV1edjtyP5Hr+bO4TaMksdxB3/NaHURcEBh/mKstm6sxYJTjiRvt+7DBAJwHXgVFEiXt1RTicChJuuP2Y02Z/cj3OvijCnSBloQDMcazSRC3Iz7lblJarsDxiOtJcxiBHkSyXCGOoPWScEqYA/As0+FKXT+YzpJj8vPAPLWhCeAnXLJeEwBJtsKPIRwAiFW70ZmGPh5RlR+gUWwHYcAXrUCiK7cPM1/10GUzbosYHfYkMVpZyR7b1dbVZa4ZusHdoTpERJ/B1kCRvr68ujK4fDV7ust4FrMILhdtuTlxnodiscsN3LSkEmA4eHDUQdo2Or+uktffXk7PjwnFjh7ssYngkP411zJrAxcbQo27NDjpvLNrg9kdPODeG4LOFj1WVoeDlqTH4QjIrBaWJFpdXgN8OiTCI9cLD2H5ZSkQDKZfdvlKq2/sS6w4DAezuHrgxz74TXLdcJYgY7dbms60oJh7E7Sf5mnkFcHTgpXbzXq1SecqeK6B241H1f7sKFabe//1MYCgpgr2kZnL9opG6pc3l+wI1axx6eNtL8URvC442TE/zvAGHkmej1qDlcbqVZsDV1qN5ZWOqYVMQdTqCtUgunRhsH9snPVl1f+W6+3nsGgYbILqbS3D/strrWFrNVUoHqj3PCcB9NsPbDZpLK8tX1Hz1pocVJsY+FM4pYvoItA8DP5X3EU6J6WT4PrWiqWSjM2kDQl/mFRJJ0ixT9HognlVWlsqUdIHQoPYysKe9QbOlJhZ2rcAxXSmOh1FlRZfG7jS1sQTdzy2eUgbBhAGby1DdXPjK+oQyAJmlHSqYSIOBPYPipQqThSCmCpVQ3rIKLWbtqV3m8utVpEqbK20VrPqyGK0tdREeX1QqFx6CMvkIawyyyMoRLXtxyXh41Xi2QRQPipb7NdaXr662tKLrPG+ckP8AHwWP5G2yJ0lodpC4yyUryiTnlHnpALi5GjMF9krwtfjCTiGMRM4F5jGfggdE1iz8aPOmA8TxMbYz8oaOA+GGA5WiHH+bsI93y2hoyb2s7ICSFOgKucNGh4e+ScN2yQI50KZgWM0jYKt2BkGGEctF5kWVmC0UgRW7ClNPcXSl6Y7JfsXCW2KvJSjHHSDWIaxv7qQWnIEuslXVshNRg+4bHsa5Kp5fsTpGt4WmsukohQbY8lGRttFIZgc5EJmuVwGPY61130k2BW/x4MoHI/BbR25Bz6wBOoq1w86or3vRpIf4BJlNkr+QRNzZRUuvCBnUxdMXPL4nCvGGZkeGSGpOZnM0EUSOxhdH0T+FMlnJnjOm+cHoG2DpDd1j15lWhq+WZhM2hYbf0fsWwbn2NIMtJGOn+CZ6S86dm1H1FBwpxRSc9DBcDa6u3sV5gh3Qn1TrgN9VzGfJaA/L47F4cIUh8MElxn5ogiFH/cIh5LofvSIvUapForf3YMNIDnexcAFj0W+oSEjHRWxwXKZIR/5wYxbSZsjClOI8AhOW1sQ4TOWuxse3ojfmgEuOLtMwQOCk431FS+JJNilCBSsZ+dY6nW2E4FmxGPBaFrMBm7A+hzu7bAHr8beAs+ZJSMOvSBjPIGe8LDC8FKBWLrs2vZ7jLxrNgFR8mqS7P0jzG4UEz7NQIiPOeKntJf9mH9bTHwatOsg0Z3cGWQjmgKxXZknklMHgFrCvZ6bODJptCcIRv0Lw5v5GJ8dKCbKG2lPDtrBE6NwE9dEA5q0mxQaLAmkSYxskhEXE6/aMWMRTNLsZISBN7Jh4LODbQpALlwnQleJm8xiY500kLyJUS9MMfxh/vT0Izb/HD4+n3/98oljAnCnYBIOaPMaWFEE2pyDIfx0SR10NHBkGI7UoEXnFSuMWc5JFdgl8DR6B24kchOVt2/c3Nm623vvzZs3rr+5s9W7d/emFPczQpOUXihrHB0L8YLILo03x5DiRGosCMriJrToLA7pEpizAriC+qCQD/zkKIupCMWmAUlNSvjyGtjU5EivED7A9Ba065Y4nEUD7tgMB54JHzu2yGH+ATOdZVZV6VkJYjb1MmKH+WiwK/ewfycZb4tUaKlAjo09qQk34uvCn9h6OAXD5cl1ypQb+/j0k9MP5/8NfEmBxA/mf0J+dfKyLfIWLpp4qlLIx7ujxfHuqDApUhRF1yvQN3Gm2ZB+GaG1iwPftoBKBQZrqAS4Tn9blkCoTBhG+rUnhKGklKICI7mvYgbTw/JGVzoKoIeJs9E2xNfiA+isLEU2QqQ4YR2Z6pcLCy5pwlYjTmlj3d7OcLs7wYnmfpqtgg2Bs8j9A3PjUqPLRFtPDTB4zJzfdwN5xhJOlzWEKIj15VcbtkAaQNIYzbq4NTkvLwDEHZn5eJd27LydJbaqTiaTho+sHegEBY3OZoS/BV18Mn8KHPPsjJxwTiXkYCFJkFZ5OSxGcvfqRlcT1apasZAmywHa/ynI47MFskjZTjon1EpaR+Ux0UaK6Ms0uUV7SujMPCrTyLELLuLH6EgPQWS5B06lkV8nYzV/wsB8/eH0s5dPwPAJ4Tz97PSD0w/NCpB0iSgc8DgGT8up5NZbAB6ow6Rh1Uf51fybIvgeH7qzcVII5/QTpDGWHgCWJ6aNtuE8XnwCyhxImg4jznt4QeBxgoaBKoiUzG5sWFIDots0ZQRu5QX6PGUJyaLP0TN4cYLFEou0NEal0cW0QTnKNGDdjfqcoZiDGhn78XdFZprwu9DQQhahXfIOdIhP0KQYkKDLz1no6Jw7JAHCdFiOGIrhl3RAJ7gEGKyAxu62tPPqJNIpFx3LqiOzDHoVMMKPSZdK/3IX64KwymgMF/btWR/dS+mA7JEpRAyE65MBJ7U/rik/Aiai2gabZLUWHRQ20AckiFCDSA76lAULoDCxjzU8luv3XDl9hZ5bCsSyC+ImmObJ1R0Q59DVUDruyBrGPLjn3II7SwRXlSH8dJkquBpG4QS+4iGAe+zDTTfE7ikPMCICww9CaKxl1JFtHc4WDfKZSH+BkKTqKy8BiLLhVm1I62QV9qDsgkC8+EL6MYb/LNOkWVUrCZbejosJZF9s0ouHvHlTtRhG5yy0ZZ0XtlcMV4HKu4Ad+rtOcR2XXcFl30hlwlguXFSccRfOhkcXCS3IMFSmFG7pImUCupAIRD6tF3h0TrXAoRsFiIZhyZPoyLqxycvvBkudqZuh65U0GeAGTubrLnAYOGVbDwecIjqAdxSFmfufhmZ7TwYe86+Jez4//dDgHWlZTtD6oyUQFgK+1Bjar/kfGUz54+lH8BPcZNDGgrlgGFavwdBvGNmik9NP2enHL59QKh7WOak5mRpOHbnJR4PEWT2c+bh/ebcHV7+igkC63hcjn0boR2vP00/nT8GW6iiQoWVllxESMoSIOpFem937wTqFm7sUi2My5GVE4QqqA5wO28TiN5oHAKzKBsFxt0HVwD3ELsgYhzG/I/rfDT13XCpj8QMVJSAaIuyZhUQjWTwCUFFIFRIe8Gi4D9/dyHerE+yHVix2Um2kmKHNOPoXX+Dm0fBjDQgV/EXJGNZHGq+LzHx3XSRUusY8KvJY38SriwxO0N5l+Z8YLo7pvOoVuZ9rSAVRwmLj+jmy3+knFyDZd//2r7okhdCvS/zpi3kaIrePVKZKRXTPUAbIX7N2JpED1zzsw2/pK2LxrbVfBCJ3KwGCeDw//WABsIiDrYl0UKoQnDp/AEkcSOZFii/oLRg9VQfvjnmU4GZwHSXhCG4quRdt1pBtFtEB4+fytNVKqY4nAcPgku9hpTJW4tDScjQlstS5YjYHKMrQb6KaJFOkoZ3qiuJRlZDEmqkuNMovYPaFDG86MunrtMEb2eyqlYQPCIjlYYhdE27wXdIf2+QFU/kFvrcnaCypSyCtfQOV1NY3X4kgqkh7Q25FK5dOCigrxSLpkGV2ay+KaJT7srasFHrKGa9Z+5TsodYiNwQcPjxoECYS4NNPUTU/RY3/ufCoTR0O4vB71Np4eTkhBXFSK2anIioZqBCxDpBGQJ0DbeA75myZiOqmZirDo5hxN3Yt6EkqRleHEXkOdLxr064Qa6tACd52jAq8XL2Y5ChTaAEoXQn2Fio4hZFZky3LAJjCS98N9oTbp7xM9PywW11M9uCCYYakypsO5vylOChu5+krB7qAWxDAL8w0tKlB3XYNKTAorrVN4QlgQjB7AjiBsFGYiHXphpPWhx8YjmtbEZRuNoSI7ZOuU1axi4WLL9Bag1Fm2cPQF6A9ijDndCdBsBDNbE2jrrUqUktGbLoNITzygPXiwWzS51FvSI80rBnp4kxGLD7S/FEsLtZehcRLN1hQUNyjkIRFVfhJrgQ/ydbfiwtA0XsCR5z9uTTKfTcUTYbx6Kq5Z5iFAvbBm2aWfYTxMDZna8LTj8AYg0uK/uY35Is+ffEF+jqgC8JgfMQO3PFMS75gDYmKrSPPckHsoljQkKoatiuqZy1vIk8L03JpOdSCniEJEkVUJwB3iVqKjKPzJ5D7jyge8yyz6+53//glHJuYleWjBXujel50zAwaKT9NdStZssmYSpgYmw0pianqLZmhfFWYYE8sYbpr3I1UxEGReP6H+X+Ch6QOupjWdUWz/AnkxaqYa/k45oWcmzkqpXyKGG/xtUhJ00KcLDUjIx7WggbldbchpgtMbj1rNRf7MHXpe5zt7Oj7hjFc1iFYJQvIQ1XpyWbqFYorFliNOXV3lowKywfMQbXawkqF+4E/pMQ3lTTfiG+G+/vcuxGUyuq5GKbhehGPp2EQ8x49AFlpLKu7In/oJypkQGIgEy8i/N776daOmSZe6t25vb1jJ47LCgtjOgUDz0SgYSJQIoDqLuk5+oVZvc4y0mBzHzgDYA7xPs1K2l2Dm9vXqODpI/oyYgZe5eGLvAmz+Vfg2IjYrnD5fi+cPn0hLotN9ba37r63dXfXubv1i3tb2zu9d7d23rl9HcNNuEukB+k4GVKUBCLB7km9qwlBl66Sc00U9lV3QDO1GUgbaAMXD7aOr3Q6jOIpPNmYJUMZKpH3eiDibJyI0AClwjEnvm1wBukRK2cqTsQIMFqPvjS+pvMgktnGFD9IwKikY5WGU3kcMTLFkw9GoXhwxAM6bol4hf1s+/at3r1bW9vX3ryzdR0+3bh2+/rWQl6M3z7rMRSN0E+g9EMxOccBoZGxyLiu+mqD+EBIjYCvwkB01PQsCnCI8UGUXl6fnp5xzlOqdGaF0YMqtSUU1LROg4blge/uWRS4DiaFoZc1HotSIaGa5HS6RMwQhnooZBy+kSCXmW8ht8JpV8ecjgd2LpysmUid83GGwSSOSzMjntYHNB+kga1UnGVEi8lwb2xXyij1yX7O+ZS6pu6+H1CiVuz4wOeHLOZTN4LGGhFVqSkwCpncetPJiR7WDlRRAKNw3Mb49QHAqbAgrOJ9nDvp0+fCErOCujQVv1sUZ02F0CAXZYsL+X4Kd4KRG/MzeNPk9HJ6+ktDfNIfTnlgD8GyL0OLHI6gDYiGGeAhsO4A09FD+SKd/iJACjLHVPjvNanqvN1G9jHxo0f29xwP0hyx1BkslmUz/FdQpvXYRNMuE/NUXY/OG6UEkJuSE7L1YK+6LAwY+vu3TKvpWSUNZ1AStTB4XiUDCBwW1c206/UDf1pzjGM5l9Rnw2r9kMCWf0hgKwuAvfJZWPVPXuFL4GxhlqcKs4orssrZ8qpruiStdGZZFvnSAh/hDFmcQK/DhR0Xf94gLVtUf5UCUMvM0ZqB0lHZFK4grsMwYWQQOjOKAgw0xkuTp9lUrPIF5LhFuVS6bdMY8wF8DhrewI1R4kaeHSVjMCxNeRZmbqm/KBGb+iQ4RDksni7pKYLWk+nfFKo8XDuRahgxSvRRiB01ZkfbNZnV0wdUsf5yAxN/ukEqaVdWeWJWz/Kk2ulfaOmrMf3CMdrYS2D0p0RoTsGfiJDARCIRP3YyG0of9w8mU0NB0d+WEGeqjCrcReC/mugSBym7KuY8d/E8NzPPdB0fi19gu6jOT3udZNyls9lMbxs0bB1alAsl5zVTU8qjO6JtFR3EJEzc8TVZJCWD4PrIynoETlF/HqUp/zzKgPuAiQGgzhT0ssSant+QWiA8qoAY+4ke1TEtu0RKFJTF4Pxzi3cEqEq6QqZIXPhI2yQl1zCUpDSR5QieqZ0K+MSBG6aA+aa6/mc5JQf1+YXg3eW/gotzAbzcyDuihsBJJQuv4DrjiE+M4LLzDpzIceYxEr2Akk8cWivp8561FXe5f1W+VWpX6QEta6r3SrO+lPhbYcKP7ccoNsjLxlMcerlS8FTHen7GW2vLff1ept9X77BErMd+JSwf/WZf3ubfkRoQ5GMp44GHfNy60ihGVTxRfDW05ZulzFM7iYB8SvQK0FutweoqN6HbL5ZXFrxWHboTf3zUTui5doeeYFbp2TSsipQysdKH+lZiP1P1Bq3LrcuPKY4juemHykQXw6FxFG+V4aWCMe/QtcQKyv71t//071aQ47vfPMH0O0b8RYAKb9f5P9KQ3jLS4gtws1S5hR17e+XM86tmmNOw2eLNy0yz6eNYw3zovwHcn4lZ61SyyFylefqXT9q59I0R1/sByGZt6VXxnX+DeYf5cyoASdPq3xNnvEVmku9V5/9+Eyp//zdhncny/3/gDcL0J1F/oyOA527BsPdnoXIGo6O12sFELGD119/+839QFBOj4wsEXKEmym509tUM3+fgozXEpMHTFxiJT6XhrLDnpwuDnlhC+3T+FfvL7zJx17/82ciHf0vBV1jrOcZQ09isEY4lKLIGykYKi1Y+kJVQL76gfMFJjaXpd2aWYIsKrA9xUVE0JXJ3lHW3yC6zCaWsX0cOlCiwLR+zzeJzsuoAjJOBZVWpNWYL4TCKVn1sgjUz/hk0KFoHR2aHV9ILKfaZtdcXeiYUp24g3icX+4b63rC5kFevuZF3lkKGITvhNC9hmTF34I5JCfkzlAFtVWS7Fwt/PkGdqyZQnqMltwZNOvmc5wVUlapcPl8ryTxScc3AYjK+yxO3kI7d9b5p2EB8PsCUP+iqfpedT1EZBHhVmqqFjfKCi66YJg6+35p4MyHV9OVFV5RhhoWrwdXrAmiLKMSFUS44UqVxzg8D0YoiFyTr5C1VVMQgBYUB2boyfAtTnPc/b/MClTPY+9IFU+nfq0xAg8sLZQZ+foCprKSTXzTMTvH/bd7fIvBWicAPISWLV7IqCvRSKj6i+VlGiRYCO6fsID8h4wJktV7ubBcJyWNZaqCfxGgu1CE4TJKeIxLGVR2wNfLB+CFTlLDA+RD7EU6VdEXOxXnRC4zvKdgiGHKX6hnycva3i+7FD8PeWHH0+7zdyICNPBNRC4Lu2bP5/yDVmfXYIvXqFuO2ucitXuBpUR4njdp1MRy4yMORztEdkVH0Jf2zOIDvVlryKY7I4Pf6BjMWwKY33siTpUihnanMUlkcYym/wKxknL+VPk/V1KIEOiBUsXwgH5vK2WUVKcyRImyKIWQfX85QeSQSiTviVbQyCIvvSX4nS49UN3zfI1Z9lx7/L4agASA=')))
baseline="e2d595e335615eb97f3ea9d899dbdf09025f8df13e01ac72c830fa2623ddff8c"
def need(ok, msg):
    if not ok:
        raise SystemExit('STOP ' + msg)

def sha(b):
    return hashlib.sha256(b).hexdigest() if b is not None else None

def read(name):
    p = root/name
    need(p.resolve() == p and not p.is_symlink(), 'linked path '+name)
    return p.read_bytes() if p.exists() else None

profile='admin/user-profile.php'
support='admin/support.php'
targets=set(assets)|{profile,support}
old_url=b"var url = profileApiUrl + '?user=' + encodeURIComponent(user) + '&p=' + page;"
new_url=b"var url = profileApiUrl + '?user=' + encodeURIComponent(user) + (arguments.length < 2 ? '&all=1' : '&p=' + page);"

def support_route(data):
    if old_url not in data:
        need(new_url in data or b"encodeURIComponent(user) + '&all=1'" in data,'unknown support profile route')
        return data
    need(data.count(old_url)==1 and new_url not in data and
         b'window.loadProfile = function(user, page)' in data and
         b'loadProfile(currentUser);' in data, 'ambiguous support route')
    return data.replace(old_url,new_url)

def history_view():
    # Keep server-specific link deletion eligibility in the original paged profile.
    view=assets['admin/support-history.php']
    start=view.index('          <?php if ($id===\'buys\'')
    end=view.index('          <?php endif ?>',start)+len('          <?php endif ?>')
    view=view[:start]+view[end:]
    button="""<button type="button" class="shManage" data-user="<?= $e($user) ?>" onclick="window.loadProfile(this.dataset.user,1)">مدیریت لینک‌ها</button>"""
    return view.replace('<div class="shInfo">','<div class="shInfo">'+button).encode()

def adapt(data):
    if sha(data)==baseline:
        return assets[profile].encode()
    if data==assets[profile].encode(): return data
    text=data.decode()
    nl='\r\n' if '\r\n' in text else '\n'
    entry=assets[profile].split('// Support requests')[1].split('$purchases =')[0]
    entry=('// Support requests'+entry).replace('\n',nl)
    if entry in text: return data
    need('pnvRenderSupportHistory' not in text,'other profile customization')
    anchors=list(re.finditer(r'(?m)^\$purchases\s*=\s*(?:\[\]|array\(\))\s*;',text))
    need(len(anchors)==1,'custom profile layout')
    i=anchors[0].start()
    if sha(data)=='ed07001437d0029be7e6300313ec041f8872f6bf580d2d007066072e29d59820':
        need('auth.php' in text[:i] and '403' in text[:i],'server profile auth')
    else:
        need('pnvAdminIsLoggedIn(' in text[:i],'profile auth')
    for token in ['$username', '$userData', 'clear_link']:
        need(token in text[:i],'profile missing '+token)
    return (text[:i]+entry+text[i:]).encode()

def smoke():
    # Run as the web service user, with only synthetic payment inputs.
    cmd=['php','-d','display_errors=stderr','-r',"""
    require 'admin/support-history.php';
    foreach (['instantPayOrderBindsCsv','pnvPaymentUsernameMatches','pnvPaymentRowIsBuy',
              'pnvNormalizeSubLink','pnvUserClearedLinkLookup','xuiLoadPayments','instantPayLoad',
              'subUsageTtlSeconds','subUsageIsDisplayExpired','pnvOrderNames','pnvOrderClock'] as $fn)
        if (!function_exists($fn)) throw new RuntimeException('missing '.$fn);
    $a=['demo','sample','plan','AUTO-9210','1405/09/05','21:28','تایید شد',
        'https://test.invalid/sub/demo99',1795715000,'خرید','',0,1499210,9210];
    $b=array_replace($a,[1=>$a[7],9=>'تمدید']);
    $groups=pnvSupportHistory('demo',[$a,$b],[]);
    if (array_map('count',$groups)!==['buys'=>1,'renews'=>1,'deposits'=>2]
        || $groups['renews'][0]['name']!=='sample'
        || !is_readable('admin/support-history.css') || !is_readable('admin/user-profile.php')) exit(1);
    echo "HISTORY TEST OK\\n";
    """]
    if os.geteuid()==0: cmd=['runuser','-u','www-data','--']+cmd
    subprocess.run(cmd,cwd=root,check=True)

def plan():
    for path,tokens in {
        'admin/support.php':['copySub','clearSubLink','user-profile.php'],
        'instant_pay_lib.php':['instantPayOrderBindsCsv','instantPayLoad'],
        'subscription_lib.php':['pnvPaymentUsernameMatches','pnvPaymentRowIsBuy','pnvUserClearedLinkLookup'],
        'sub_usage_lib.php':['subUsageIsDisplayExpired','subUsageTtlSeconds'],
    }.items():
        data=read(path) or b''
        for token in tokens: need(token.encode() in data,path+' missing '+token)
    route=read('bigjay_controller/user-profile.php')
    if route: need(b'/admin/' in route and b'require' in route,'custom controller routing')
    changes={}
    page=read(support)
    paged=old_url in page or new_url in page
    for name,value in {**assets,support:''}.items():
        old=read(name)
        new=value.encode()
        if name==support:
            new=support_route(old)
        elif name==profile:
            need(old,'missing '+name)
            new=adapt(old)
        elif name=='admin/order_time.php' and old:
            need(all(t in old for t in (b'function pnvOrderClock(',b'function pnvOrderKey(',b'function pnvOrderNames(')),'order helper conflict')
            new=old
        else:
            if paged and name=='admin/support-history.php':
                new=history_view()
            if paged and name=='admin/support-history.css':
                new+=b'\n#profileHost .sh .shManage{background:#233852;color:#d9ebff;font:inherit;width:auto;border:0;border-radius:10px;padding:7px 12px;cursor:pointer}\n'
            need(old in (None,new),'custom '+name)
        if name.endswith('.php'):
            subprocess.run(['php','-l'],input=new,check=True,stdout=subprocess.DEVNULL)
        if old!=new:
            changes[name]=old,new
            print('READY',name)
        else: print('CURRENT',name)
    if not changes:
        smoke()
        print('SUPPORT ROUTE OK')
    print('PRECHECK OK | CHANGES',len(changes))
    return changes

def write(name, data):
    p = root/name
    if data is None:
        p.unlink()
        return
    p.parent.mkdir(mode=0o755,exist_ok=True)
    fd,tmp = tempfile.mkstemp(dir=p.parent,prefix='.support99-',suffix=p.suffix)
    try:
        with os.fdopen(fd,'wb') as out:
            out.write(data)
            out.flush()
            os.fsync(out.fileno())
        if p.exists():
            st = p.stat()
            os.chown(tmp,st.st_uid,st.st_gid)
            shutil.copymode(p,tmp)
        else:
            os.chmod(tmp,0o644)
        os.replace(tmp,p)
    finally:
        Path(tmp).unlink(missing_ok=True)

def change(changes, validate):
    done = []
    try:
        for name,(old,new) in changes.items():
            need(read(name)==old,'changed '+name)
            write(name,new)
            done.append(name)
        validate()
    except BaseException:
        for name in reversed(done):
            write(name, changes[name][0])
        raise

def apply():
    changes = plan()
    if not changes:
        return
    d = Path(tempfile.mkdtemp(dir=home,prefix='pnv-support99-'))
    meta = {}
    for name,(old,new) in changes.items():
        if old is not None:
            dest = d/name
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(root/name,dest)
            need(dest.read_bytes()==old,'backup mismatch')
        meta[name] = [sha(old),sha(new)]
    (d/'manifest.json').write_text(json.dumps(meta))
    print('BACKUP',d)
    def verify():
        need(not plan(),'post-check')
        latest.write_text(str(d))
    change(changes,verify)
    print('APPLY OK')

def rollback():
    d = Path(latest.read_text().strip())
    need(d.parent==home and d.name.startswith('pnv-support99-'),'backup path')
    changes = {}
    for name,(a,b) in reversed(json.loads((d/'manifest.json').read_text()).items()):
        need(name in targets,'invalid target')
        current = read(name)
        old = (d/name).read_bytes() if a else None
        need(sha(current)==b and sha(old)==a,'rollback conflict '+name)
        changes[name] = current,old
    change(changes,lambda:None)
    print('ROLLBACK OK')

if __name__=='__main__':
    os.umask(0o022)
    need(len(sys.argv)==2 and sys.argv[1] in ('check','apply','rollback'),'use check, apply or rollback')
    with (home/'.pnv-support99.lock').open('a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        {'check':plan,'apply':apply,'rollback':rollback}[sys.argv[1]]()
