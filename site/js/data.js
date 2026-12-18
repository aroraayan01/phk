// Products, and everything the wallet says.
export const PRODUCTS = [
  { id: 'batua', name: 'Batua', what: 'Bifold wallet', price: 1499, floor: 1099, bg: 'sky', colours: ['tan', 'oxblood', 'black'], says: 'Khaali bhi accha lagta hoon.', size: '11 x 9.4 cm', fits: '8 cards, notes, ek purani photo', eyes: [.33, .29, .47, .295, .066] },
  { id: 'kandha', name: 'Kandha', what: 'Sling bag', price: 3499, floor: 2599, bg: 'pink', colours: ['oxblood', 'tan', 'black'], says: 'Phone, lipstick, 14 purane bill.', size: '23 x 15.5 x 6 cm', fits: 'Phone, wallet, powerbank, snacks', eyes: [.39, .485, .53, .49, .066] },
  { id: 'patti', name: 'Patti', what: 'Card holder', price: 799, floor: 549, bg: 'haldi', colours: ['black', 'tan', 'bottle'], says: 'Cash? Woh kya hota hai?', size: '10.4 x 7.6 cm', fits: '6 cards', eyes: [.46, .295, .61, .3, .066] },
  { id: 'jhola', name: 'Jhola', what: 'Tote bag', price: 4999, floor: 3799, bg: 'mint', colours: ['tan', 'black', 'bottle'], says: 'Dhaniya free mein daal dena.', size: '34 x 29 x 11 cm', fits: 'Laptop, tiffin, poori zindagi', eyes: [.4, .375, .51, .38, .052] },
  { id: 'peti', name: 'Peti', what: 'Belt', price: 1299, floor: 949, bg: 'haldi', colours: ['tan', 'black'], sizes: ['30', '32', '34', '36', '38', '40'], says: 'Shaadi season hai. Ek hole aur?', size: '3.6 cm wide', fits: 'Pet, khaane se pehle aur baad', eyes: [.53, .345, .67, .345, .06] },
  { id: 'safar', name: 'Safar', what: 'Passport cover', price: 1199, floor: 849, bg: 'mint', colours: ['oxblood', 'bottle', 'tan'], says: 'Visa ka pata nahi. Cover ready hai.', size: '14.4 x 10 cm', fits: 'Passport, boarding pass, 2 cards', eyes: [.43, .19, .56, .195, .06] },
  { id: 'daftar', name: 'Daftar', what: 'Laptop sleeve, 14 inch', price: 2499, floor: 1849, bg: 'sky', colours: ['black', 'tan'], says: 'Work from home. Matlab bed se.', size: '35 x 25 cm', fits: '13 and 14 inch laptops', eyes: [.46, .235, .6, .24, .06] },
  { id: 'chaabi', name: 'Chaabi', what: 'Key ring', price: 449, floor: 299, bg: 'pink', colours: ['bottle', 'oxblood', 'tan'], says: 'Main yahin hoon. Tu dhoond raha hai.', size: '9 x 2.9 cm', fits: '5 keys, 3 of them mystery keys', eyes: [.385, .41, .505, .47, .055] },
]
export const COLOURS = { tan: ['Tan', '#b8621f'], oxblood: ['Oxblood', '#5a1016'], black: ['Black', '#17161a'], bottle: ['Bottle green', '#12402f'] }
export const get = id => PRODUCTS.find(p => p.id === id)
export const img = (id, colour) => `img/p/${id}-${colour}.webp`
export const rs = n => '₹' + Math.round(n).toLocaleString('en-IN')

// What the wallet says. "/" is a line break, [price] is filled in.
export const LINES = {
  hello: ['Bol,/kitna dega?', 'Price drag kar./Darr mat.', 'Dekh kya/raha hai?', 'Bohni ka/time hai.', 'Dheere bol./Padosi sunenge.'],
  // while the price is being dragged: [share of sticker price, line]
  drag: [[.03, 'Free mein/chahiye?'], [.3, 'PAGAL/HAI KYA?'], [.45, 'Pagal/hai kya?'], [.58, 'Arre arre/arre arre'], [.7, 'Bhai. Mazaak/mat kar.'], [.8, 'Hmm. Aur/thoda?'], [.9, 'Haan haan,/sun raha hoon'], [1, 'Ab aaya na/line pe.']],
  insult: ['PAGAL/HAI KYA?', 'Itne mein toh/dabba bhi nahi.', 'Chal hat./[price] de.', 'Meri mummy/ro degi.'],
  low: ['Na na./[price] kar.', 'Petrol ka kharcha/nikal. [price].', '[price]./Tera na mera.', 'Tu bhai hai./[price].'],
  last: ['Last price./[price].', 'Bas. [price]./Ab ro mat.'],
  deal: ['Chal,/le ja.', 'Theek hai. Kisi/ko batana mat.', 'Loot liya/mujhe.', 'Done. Ab/bhaag yahan se.'],
  poke: ['Oye!', 'Gudgudi/hoti hai.', 'Haath/hata.', 'Bas kar/yaar.', 'MUMMY!', 'Ek baar aur/karke dikha.'],
}
