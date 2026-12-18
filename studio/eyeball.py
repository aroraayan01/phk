import sys, os; sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from kit import *
reset(); ball('e', (0, 0, 2), 2); studio(6, floor=False); camera(0, 8, 60, (0, 0, 2), 505); setup(300, 300, 64); shoot(os.path.join(HERE, 'out', 'eyeball.png'))
