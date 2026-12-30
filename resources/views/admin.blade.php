@extends('staff-layout', ['portal' => 'admin', 'isLogin' => $screen === 'login'])

@section('title', 'Store management')
@section('loginTitle', 'Manager sign in')

@section('loginHelp')
    <h4>If you Forget Password ,Please Contact your IT Department</h4>
@endsection

@section('navigation')
    <a href="{{ route('admin.index') }}">Products</a>
    <a href="{{ route('admin.index') }}#orders">Orders</a>
@endsection

@section('content')
@if($screen==='home')
<div class="toolbar"><h1>Products</h1><a class="action" href="{{route('admin.new')}}">+ Add product</a></div>
<div class="grid">
@foreach($products as $catalogProduct)
<a class="product card" href="{{route('admin.edit',$catalogProduct)}}">
<img src="{{$catalogProduct->image_path?route('product.image',$catalogProduct->image_path):asset('catalog/'.$catalogProduct->id.'.png')}}" alt="">
<div><small>{{$catalogProduct->category}}</small><p><strong>{{$catalogProduct->name}}</strong></p>
<small class="{{$catalogProduct->stock?'':'missing'}}">{{$catalogProduct->stock}} in stock · {{$catalogProduct->variants->count()}} options</small></div>
<span class="price">&#36;{{$catalogProduct->price}}</span>
</a>
@endforeach
</div>
<div class="toolbar" id="orders"><h2>Orders ({{$orders->total()}})</h2><a class="action" href="{{ route('delivery.index') }}">Delivery queue</a></div>
<section class="card">
@forelse($orders as $order)
<div class="order"><div><strong>#LM-{{$order->id}}</strong><p class="muted">{{$order->created_at->format('d M Y')}} · &#36;{{$order->total}}</p></div>
<div><details><summary>Items & delivery</summary>
@foreach($order->items as $orderItem)
<p>{{$orderItem->quantity}} × {{$products[$orderItem->product_id]->name}} · {{$orderItem->color ?: $products[$orderItem->product_id]->color}} / {{$orderItem->size}}</p>
@endforeach
@include('delivery-address')
</details></div>
<strong>{{$order->status}}</strong>
@php($nextStatus=['Processing'=>'Shipped','Shipped'=>'Delivered'][$order->status]??null)
@if($nextStatus)
<form method="post" action="{{route('admin.status',$order)}}">@csrf<button name="status" value="{{$nextStatus}}">Mark as {{strtolower($nextStatus)}}</button></form>
@endif
</div>
@empty
<div class="order muted">No orders yet.</div>
@endforelse
</section>
<div class="toolbar">
@if($orders->previousPageUrl())<a href="{{$orders->previousPageUrl()}}#orders">Newer orders</a>@endif
@if($orders->nextPageUrl())<a href="{{$orders->nextPageUrl()}}#orders">Older orders</a>@endif
</div>
@elseif($screen==='editor')
<div class="editor">
<div class="toolbar"><h1>{{$product?'Edit product':'New product'}}</h1><a href="{{route('admin.index')}}">Back to store</a></div>
<form class="card stack" method="post" enctype="multipart/form-data" action="{{route('admin.save',$product)}}">
@csrf
<input type="hidden" name="version" value="{{old('version',$product?->version)}}">
<div class="row">
@if($product)<img class="preview" src="{{$product->image_path?route('product.image',$product->image_path):asset('catalog/'.$product->id.'.png')}}" alt="">@endif
<label>Product photo · JPG, PNG or WebP up to 2 MB<input type="file" name="image" accept="image/jpeg,image/png,image/webp" @required(!$product)></label>
</div>
<label>Product name<input name="name" value="{{old('name',$product?->name)}}" required></label>
<div class="row">
<label>Category<input name="category" value="{{old('category',$product?->category)}}" required></label>
<label>Price ($)<input name="price" type="number" min="1" value="{{old('price',$product?->price)}}" required></label>
<label>Original price ($)<input name="old" type="number" min="1" value="{{old('old',$product?->old?:'')}}"></label>
</div>
<label>Description<textarea name="description" rows="3" required>{{old('description',$product?->description)}}</textarea></label>
<label>Size guide<textarea name="size_guide" rows="4" placeholder="One measurement per line, including units">{{old('size_guide',$product?->size_guide)}}</textarea></label>
<div><h2>Inventory</h2><small>Set stock to zero to mark a size and color as sold out.</small>
@php($variantRows=old('variants',$product?->variants->toArray()??[[]]))
<div id="variants">
@foreach($variantRows as $variantIndex=>$variant)
@php($isExistingVariant=$variantIndex<($product?->variants->count()??0))
<div class="options">
<label>Color<input name="variants[{{$variantIndex}}][color]" value="{{$variant['color']??''}}" @readonly($isExistingVariant) required></label>
<label>Size<input name="variants[{{$variantIndex}}][size]" value="{{$variant['size']??''}}" @readonly($isExistingVariant) required></label>
<label>Stock<input name="variants[{{$variantIndex}}][stock]" type="number" min="0" value="{{$variant['stock']??0}}" required></label>
@if(!$isExistingVariant && $loop->index>0)<button type="button" class="secondary remove" aria-label="Remove option">×</button>@endif
</div>
@endforeach
</div>
<button type="button" class="secondary" id="add">+ Add option</button></div>
<button>Save product</button>
</form>
</div>
<script>
const variants=document.getElementById('variants');
let nextIndex={{count($variantRows) ? max(array_map('intval',array_keys($variantRows)))+1 : 0}};
/** يضيف صفًا جديدًا بخانات فارغة ورقم مستقل لكل خيار */
document.getElementById('add').onclick=()=>{
 const variantRow=variants.firstElementChild.cloneNode(true);
 for(const input of variantRow.querySelectorAll('input')){
  input.name=input.name.replace(/\[\d+\]/,'['+nextIndex+']');
  input.readOnly=false;
  input.value=input.type==='number'?'0':'';
 }
 nextIndex++;
 const removeButton=document.createElement('button');
 removeButton.type='button';
 removeButton.textContent='×';
 removeButton.setAttribute('aria-label','Remove option');
 removeButton.className='secondary remove';
 variantRow.append(removeButton);
 variants.append(variantRow);
 variantRow.querySelector('input').focus();
};
/** يحذف صف الخيار الجديد عند الضغط على زر الإزالة */
variants.addEventListener('click',event=>{
 if(event.target.matches('.remove'))event.target.closest('.options').remove();
});
</script>
@endif
@endsection
